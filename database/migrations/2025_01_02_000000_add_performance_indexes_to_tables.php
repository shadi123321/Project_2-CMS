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
        // 1. Indexes for the USERS table
        Schema::table('users', function (Blueprint $table) {
            // FIXED: Putting the government_entity_id index where the column actually exists
             
            // Performance index for sector filtering on users
            $table->index('sector_id', 'idx_users_sector_id');
        });

        // 2. Indexes for the COMPLAINTS table
        Schema::table('complaints', function (Blueprint $table) {
            // Foreign keys are great candidates for indexes to speed up relationships/joins
            $table->index('user_id', 'idx_complaints_user_id');
            $table->index('sector_id', 'idx_complaints_sector_id');
            $table->index('complaint_type_id', 'idx_complaints_complaint_type_id');
            
            // Indexing status since you will likely filter complaints by 'new', 'processing', etc.
            $table->index('status', 'idx_complaints_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop indexes from USERS table
        Schema::table('users', function (Blueprint $table) {
             $table->dropIndex('idx_users_sector_id');
        });

        // Drop indexes from COMPLAINTS table
        Schema::table('complaints', function (Blueprint $table) {
            $table->dropIndex('idx_complaints_user_id');
            $table->dropIndex('idx_complaints_sector_id');
            $table->dropIndex('idx_complaints_complaint_type_id');
            $table->dropIndex('idx_complaints_status');
        });
    }
}; 