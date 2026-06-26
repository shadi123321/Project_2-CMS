<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {

            $table->id();

            $table->string('name');
            $table->string('email')->unique();
$table->string('university_id', 9)->unique()->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');

            // NEW: citizen = 0, employee = 1, admin = 2 (اختياري)
            $table->boolean('Role_status')->default(0);
    $table->unsignedTinyInteger('academic_year')->nullable();
    $table->string('specialization')->nullable();
 
      $table->unsignedBigInteger('sector_id')->nullable();

$table->foreign('sector_id')
      ->references('sector_id')
      ->on('sectors')
      ->onDelete('set null');

            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }
    
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
