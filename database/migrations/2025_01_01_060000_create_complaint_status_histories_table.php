<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_status_histories', function (Blueprint $table) {

    $table->id('history_id');

    $table->foreignId('complaint_id')
      ->constrained('complaints')
      ->cascadeOnDelete();
      
    // الموظف الذي عالج الحالة
    $table->foreignId('handled_by')
          ->nullable()
          ->constrained('users')
          ->nullOnDelete();

    $table->enum('status', ['new', 'processing', 'resolved', 'rejected']);

    $table->text('note')->nullable();

    $table->timestamp('changed_at')->useCurrent();
});
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_status_histories');
    }
};
