<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {

            $table->id();

            $table->string('title');

            $table->string('reference_number')->unique();

            $table->foreignId('user_id')
                  ->constrained('users')
                  ->restrictOnDelete();

            $table->boolean('is_anonymous')->default(false);

            $table->foreignId('sector_id')
                  ->constrained('sectors', 'sector_id')
                  ->restrictOnDelete();

            $table->foreignId('complaint_type_id')
                  ->constrained('complaint_types')
                  ->restrictOnDelete();

            $table->text('description')->nullable();

            $table->enum('status', [
                'new',
                'processing',
                'resolved',
                'forwarded',
                'rejected'
            ])->default('new');

            $table->enum('priority', [
                'low',
                'normal',
                'high',
                'urgent'
            ])->default('normal');

            $table->foreignId('locked_by')
                  ->nullable()
                  ->constrained('users')
                  ->nullOnDelete();

            $table->timestamp('locked_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaints');
    }
};