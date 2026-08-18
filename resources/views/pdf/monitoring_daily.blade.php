<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans; font-size: 12px; color: #111; }

        h3 { margin: 0 0 4px 0; }
        h4 {
            margin: 0 0 10px 0;
            padding-bottom: 4px;
            border-bottom: 2px solid #333;
            font-size: 14px;
        }

        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #000; padding: 6px; text-align: left; }
        th { background: #eee; }

        /* ============================================================
        | ✅ جديد — قسم الإحصائيات العامة (أعلى التقرير، قبل جدول السجلات)
        ============================================================ */

        .summary-table { border: none; margin-bottom: 14px; }
        .summary-table td {
            border: 1px solid #ccc;
            padding: 10px;
            text-align: center;
            width: 50%;
        }
        .summary-number { font-size: 22px; font-weight: bold; }
        .summary-label { font-size: 10px; color: #555; margin-top: 2px; }

        .status-table { margin-bottom: 22px; }
        .status-table th { text-align: center; }
        .status-table td { text-align: center; }
        .status-table td:first-child { text-align: left; }

        .status-dot {
            display: inline-block;
            width: 9px;
            height: 9px;
            border-radius: 2px;
            margin-right: 6px;
        }

        .section-spacer { height: 6px; }
    </style>
</head>
<body>

<h3>Daily Complaints Monitoring Report</h3>
<p>Date: {{ $date ?? 'All dates' }}</p>

<div class="section-spacer"></div>

{{-- ============================================================
   ✅ جديد — قسم الإحصائيات العامة، نفس بيانات لوحة الأدمن بالضبط
   (إجمالي الشكاوى، عدد كل حالة مع نسبتها المئوية، عدد الموظفين)
   ============================================================ --}}
@if(isset($stats))
    <h4>Summary Statistics</h4>

    <table class="summary-table">
        <tr>
            <td>
                <div class="summary-number">{{ $stats['total_complaints'] ?? 0 }}</div>
                <div class="summary-label">TOTAL COMPLAINTS</div>
            </td>
            <td>
                <div class="summary-number">{{ $stats['employee_count'] ?? 0 }}</div>
                <div class="summary-label">TOTAL EMPLOYEES</div>
            </td>
        </tr>
    </table>

    @php
        // ترتيب وأسماء وألوان عرض الحالات — منطقي بترتيب دورة حياة الشكوى
        $statusMeta = [
            'new'        => ['label' => 'New',        'color' => '#2563eb'],
            'processing' => ['label' => 'Processing',  'color' => '#d97706'],
            'forwarded'  => ['label' => 'Forwarded',   'color' => '#7c3aed'],
            'resolved'   => ['label' => 'Resolved',    'color' => '#16a34a'],
            'rejected'   => ['label' => 'Rejected',    'color' => '#dc2626'],
        ];
        $statusCounts = $stats['status_counts'] ?? [];
        $statusPercentages = $stats['status_percentages'] ?? [];
    @endphp

    <table class="status-table">
        <thead>
            <tr>
                <th>Status</th>
                <th>Count</th>
                <th>Percentage</th>
            </tr>
        </thead>
        <tbody>
            @foreach($statusMeta as $key => $meta)
                <tr>
                    <td>
                        <span class="status-dot" style="background: {{ $meta['color'] }};"></span>
                        {{ $meta['label'] }}
                    </td>
                    <td>{{ $statusCounts[$key] ?? 0 }}</td>
                    <td>{{ $statusPercentages[$key] ?? 0 }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- ============================================================
   جدول سجلات تغييرات الحالة (الجزء الأصلي — بدون أي تعديل بالمنطق)
   ============================================================ --}}

<h4>Complaint Records</h4>

<table>
    <thead>
        <tr>
            <th>Reference</th>
            <th>Citizen</th>
            <th>Status</th>
            <th>Note</th>
            <th>Handled By</th>
            <th>Date</th>
        </tr>
    </thead>
    <tbody>
        @forelse($data as $row)
            <tr>
                <td>{{ $row->reference_number }}</td>
                <td>{{ $row->citizen_name }}</td>
                <td>{{ $row->status }}</td>
                <td>{{ $row->note }}</td>
                <td>{{ $row->handled_by_employee ?? '-' }}</td>
                <td>{{ $row->changed_at }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="6" style="text-align:center; color:#666;">No records for this date.</td>
            </tr>
        @endforelse
    </tbody>
</table>

</body>
</html>
