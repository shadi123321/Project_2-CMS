<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
   public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {

    $table->id();

$table->string('title');
    $table->string('reference_number')->unique();

    // صاحب الشكوى
    $table->foreignId('user_id')
          ->constrained('users')
          ->cascadeOnDelete();
            $table->boolean('is_anonymous')->default(false);

    // القطاع المسؤول
    $table->unsignedBigInteger('sector_id');

    $table->foreign('sector_id')
          ->references('sector_id')
          ->on('sectors')
          ->onDelete('restrict');

    // نوع الشكوى
    $table->foreignId('complaint_type_id')
          ->constrained('complaint_types')
          ->cascadeOnDelete();

 
    $table->text('description')->nullable();

    $table->enum('status', [
        'new',
        'processing',
        'resolved',
        'forwarded ',
        'rejected'
    ])->default('new');

    $table->timestamps();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('complaints');
    }
};
