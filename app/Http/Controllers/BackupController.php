<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;
use ZipArchive;
use Carbon\Carbon;

/*
|==========================================================================
| ✅ جديد بالكامل — ميزة النسخ الاحتياطي (Backup) للأدمن
|==========================================================================
| فكرة التصميم: نسخة احتياطية "كاملة" فعلياً حسب طلبك — مو بس قاعدة
| البيانات، كمان كل الملفات المرفوعة (مرفقات الشكاوى). كل نسخة بتصير
| ملف .zip واحد فيه:
|   1) database.sql — نسخة SQL كاملة من قاعدة البيانات (عبر mysqldump)
|   2) attachments/  — نسخة كاملة من storage/app/public (كل المرفقات)
|
| ليش mysqldump عبر Process (مو exec() مباشرة)؟ لأن Process (من مكتبة
| Symfony المرفقة أصلاً بلارافيل) بيبني الأمر كمصفوفة منفصلة (array)
| بدل نص واحد ملزوق — هذا يمنع تماماً أي احتمال حقن أوامر (Command
| Injection)، وهي الطريقة الآمنة المعتمدة رسمياً بلارافيل لتشغيل أوامر
| خارجية. وتمرير كلمة سر قاعدة البيانات عبر متغيّر بيئة (MYSQL_PWD) بدل
| كتابتها بالأمر مباشرة، حتى ما تظهر بقائمة العمليات الشغّالة بالسيرفر
| (ps aux) — تفصيلة أمنية صغيرة بس مهمة.
|==========================================================================
*/
class BackupController extends Controller
{
    private function backupDir(): string
    {
        $dir = storage_path('app/backups');
        if (!File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }
        return $dir;
    }

    // ──────────────────────────────────────────────
    // GET /admin/backups — قائمة كل النسخ الموجودة
    // ──────────────────────────────────────────────
    public function index()
    {
        $files = collect(File::files($this->backupDir()))
            ->filter(fn($f) => $f->getExtension() === 'zip')
            ->map(function ($f) {
                return [
                    'filename'     => $f->getFilename(),
                    'size_bytes'   => $f->getSize(),
                    'size_human'   => $this->humanFileSize($f->getSize()),
                    'created_at'   => Carbon::createFromTimestamp($f->getMTime())->toIso8601String(),
                ];
            })
            ->sortByDesc('created_at')
            ->values();

        return response()->json([
            'status'       => true,
            'backups'      => $files,
            'total_size'   => $this->humanFileSize($files->sum('size_bytes')),
        ]);
    }

    // ──────────────────────────────────────────────
    // POST /admin/backups — إنشاء نسخة احتياطية جديدة الآن
    // ──────────────────────────────────────────────
    public function store(Request $request)
    {
        $timestamp = now()->format('Y_m_d_His');
        $zipFilename = "backup_{$timestamp}.zip";
        $zipPath = $this->backupDir() . DIRECTORY_SEPARATOR . $zipFilename;

        // ملف SQL مؤقت — يُحذف بعد ما ينضم للـ zip
        $tmpSqlPath = storage_path("app/backups/tmp_{$timestamp}.sql");

        try {
            $this->dumpDatabase($tmpSqlPath);
        } catch (ProcessFailedException $e) {
            @unlink($tmpSqlPath);
            return response()->json([
                'status'  => false,
                // ⚠️ خطأ شائع لو mysqldump غير مثبَّت أو مو بالـ PATH بسيرفرك
                'message' => 'Database dump failed. Make sure mysqldump is installed and available in PATH. ' . $e->getMessage(),
            ], 500);
        }

        // ⚠️ إصلاح — تحقّق إن mysqldump فعلاً أنتج ملف حقيقي وغير فاضي.
        // من غير هذا الفحص، لو mysqldump "نجح" تقنياً (exit code 0) بس
        // طلّع ملف فاضي أو ناقص لأي سبب (مساحة قرص، صلاحيات...)، كنا
        // نكمل نبني zip "ناجح" فيه بيانات تالفة أو ناقصة بصمت تام.
        if (!File::exists($tmpSqlPath) || filesize($tmpSqlPath) === 0) {
            @unlink($tmpSqlPath);
            return response()->json([
                'status'  => false,
                'message' => 'Database dump produced an empty file. Backup aborted.',
            ], 500);
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpSqlPath);
            return response()->json(['status' => false, 'message' => 'Could not create backup archive.'], 500);
        }

        // 1) نسخة قاعدة البيانات
        $zip->addFile($tmpSqlPath, 'database.sql');

        // 2) كل الملفات المرفوعة (مرفقات الشكاوى وأي ملف عام تاني)
        $publicStorage = storage_path('app/public');
        if (File::exists($publicStorage)) {
            $this->addFolderToZip($zip, $publicStorage, 'attachments');
        }

        // ⚠️ إصلاح جذري — close() بيرجّع boolean بالنجاح/الفشل، وما كان
        // فيه أي تحقق منه! ZipArchive::addFile() كسول (lazy) — قراءة
        // وضغط الملفات المُضافة فعلياً بتصير وقت close() لا وقت addFile()
        // نفسها. لو close() فشل (مساحة قرص، صلاحيات، أو ملف مقفول
        // مؤقتاً من برنامج تاني بويندوز)، كان الكود يكمّل عادي ويرجّع
        // "Backup created successfully" مع ملف zip فعلياً تالف أو ناقص —
        // بالضبط سبب رسالة "الأرشيف معطوب" اللي طلعت معك.
        if (!$zip->close()) {
            @unlink($tmpSqlPath);
            @unlink($zipPath);
            return response()->json([
                'status'  => false,
                'message' => 'Failed to finalize the backup archive (zip close failed).',
            ], 500);
        }

        // تحقق أخير: الملف موجود فعلاً وحجمه معقول (مو صفر بايت)
        if (!File::exists($zipPath) || filesize($zipPath) === 0) {
            @unlink($tmpSqlPath);
            return response()->json([
                'status'  => false,
                'message' => 'Backup archive was not created correctly.',
            ], 500);
        }

        @unlink($tmpSqlPath); // نحذف ملف الـ SQL المؤقت، بقي بس داخل الـ zip

        return response()->json([
            'status'  => true,
            'message' => 'Backup created successfully.',
            'backup'  => [
                'filename'   => $zipFilename,
                'size_bytes' => filesize($zipPath),
                'size_human' => $this->humanFileSize(filesize($zipPath)),
                'created_at' => now()->toIso8601String(),
            ],
        ]);
    }

    // ──────────────────────────────────────────────
    // GET /admin/backups/{filename}/download
    // ──────────────────────────────────────────────
    public function download(string $filename)
    {
        $path = $this->safeBackupPath($filename);

        if (!$path || !File::exists($path)) {
            return response()->json(['status' => false, 'message' => 'Backup not found.'], 404);
        }

        // ⚠️ إصلاح جذري لمشكلة "الأرشيف معطوب" — السبب الشائع جداً على
        // XAMPP/Windows: إعداد zlib.output_compression بملف php.ini (شغّال
        // افتراضياً بأغلب تنصيبات XAMPP) بيحاول يضغط الـ output stream
        // تبع الاستجابة بنفسه — وبما إنه الملف أصلاً .zip (مضغوط سلفاً)،
        // ضغطه مرة تانية أثناء الإرسال بيفسد البايتات الثنائية الخام،
        // فيوصل المتصفح ملف "شكله سليم" (نفس الحجم تقريباً) بس فعلياً
        // تالف البنية الداخلية — بالضبط اللي WinRAR بيبلّغ عنه "الأرشيف
        // معطوب" رغم إنه قادر يعرض أسماء الملفات جواه (الفهرس الأولي
        // سليم، البيانات الفعلية مش سليمة).
        if (ob_get_level()) {
            ob_end_clean();
        }
        ini_set('zlib.output_compression', 'Off');

        return response()->download($path, $filename, [
            'Content-Type' => 'application/zip',
        ]);
    }

    // ──────────────────────────────────────────────
    // DELETE /admin/backups/{filename}
    // ──────────────────────────────────────────────
    public function destroy(string $filename)
    {
        $path = $this->safeBackupPath($filename);

        if (!$path || !File::exists($path)) {
            return response()->json(['status' => false, 'message' => 'Backup not found.'], 404);
        }

        File::delete($path);

        return response()->json(['status' => true, 'message' => 'Backup deleted.']);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    // ⚠️ أمان — يمنع Path Traversal (مثلاً filename = "../../.env")
    // عبر التأكد إنه الاسم النهائي المسموح به يطابق حرفياً اسم ملف
    // بسيط داخل مجلد backups فقط، بدون أي مسار إضافي
    private function safeBackupPath(string $filename): ?string
    {
        $safeName = basename($filename);

        if ($safeName !== $filename || !str_ends_with($safeName, '.zip')) {
            return null;
        }

        return $this->backupDir() . DIRECTORY_SEPARATOR . $safeName;
    }








    // private function dumpDatabase(string $outputPath): void
    // {
    //     $connection = config('database.default');
    //     $db = config("database.connections.{$connection}");

    //     $process = new Process([
    //         'mysqldump',
    //         '--host=' . ($db['host'] ?? '127.0.0.1'),
    //         '--port=' . ($db['port'] ?? '3306'),
    //         '--user=' . ($db['username'] ?? 'root'),
    //         '--single-transaction',
    //         '--quick',
    //         '--result-file=' . $outputPath,
    //         $db['database'],
    //     ]);

    //     // ✅ كلمة السر عبر متغيّر بيئة، مو نص بالأمر مباشرة — ما بتظهر
    //     // بقائمة العمليات الشغّالة بالسيرفر (ps aux)
    //     if (!empty($db['password'])) {
    //         $process->setEnv(['MYSQL_PWD' => $db['password']]);
    //     }

    //     $process->setTimeout(300); // 5 دقائق كحد أقصى لقواعد بيانات كبيرة
    //     $process->run();

    //     if (!$process->isSuccessful()) {
    //         throw new ProcessFailedException($process);
    //     }
    // }



private function dumpDatabase(string $outputPath): void
{
    $connection = config('database.default');
    $db = config("database.connections.{$connection}");

    $mysqldumpBinary = env(
        'MYSQLDUMP_PATH',
        'C:/xampp/mysql/bin/mysqldump.exe'
    );

    // التأكد أن mysqldump موجود
    if (!File::exists($mysqldumpBinary)) {
        throw new \RuntimeException(
            "mysqldump.exe not found at: {$mysqldumpBinary}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Windows environment
    |--------------------------------------------------------------------------
    | mysqldump على Windows يحتاج بيئة النظام، وخصوصًا SYSTEMROOT
    | حتى يستطيع تهيئة Winsock وإنشاء TCP/IP socket.
    */

    $environment = [
        'SYSTEMROOT' => getenv('SYSTEMROOT') ?: getenv('SystemRoot') ?: 'C:\\Windows',
        'WINDIR'    => getenv('WINDIR') ?: getenv('windir') ?: 'C:\\Windows',
        'PATH'      => getenv('PATH') ?: '',
        'TEMP'      => getenv('TEMP') ?: sys_get_temp_dir(),
        'TMP'       => getenv('TMP') ?: sys_get_temp_dir(),
        'COMSPEC'   => getenv('COMSPEC') ?: 'C:\\Windows\\System32\\cmd.exe',
    ];

    // الحفاظ على متغيرات البيئة الموجودة أصلًا
    foreach (['SYSTEMROOT', 'WINDIR', 'PATH', 'TEMP', 'TMP', 'COMSPEC'] as $key) {
        if (!empty($_SERVER[$key])) {
            $environment[$key] = $_SERVER[$key];
        }

        if (!empty($_ENV[$key])) {
            $environment[$key] = $_ENV[$key];
        }
    }

    // إذا كانت قاعدة البيانات لديها كلمة مرور
    if (!empty($db['password'])) {
        $environment['MYSQL_PWD'] = $db['password'];
    }

    $process = new Process([
        $mysqldumpBinary,

        '--protocol=TCP',

        '--host=' . ($db['host'] ?? '127.0.0.1'),

        '--port=' . ($db['port'] ?? '3306'),

        '--user=' . ($db['username'] ?? 'root'),

        '--single-transaction',

        '--quick',

        '--result-file=' . $outputPath,

        $db['database'],
    ]);

    $process->setEnv($environment);

    $process->setTimeout(300);

    $process->run();

    if (!$process->isSuccessful()) {
        throw new ProcessFailedException($process);
    }
}






    private function addFolderToZip(ZipArchive $zip, string $folder, string $zipSubFolder): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($folder, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $file) {
            if ($file->isDir()) {
                continue;
            }
            $filePath = $file->getRealPath();
            $relativePath = $zipSubFolder . '/' . substr($filePath, strlen($folder) + 1);
            $zip->addFile($filePath, $relativePath);
        }
    }

    private function humanFileSize(int $bytes): string
    {
        if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576)    return round($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024)       return round($bytes / 1024, 2) . ' KB';
        return $bytes . ' B';
    }
}
