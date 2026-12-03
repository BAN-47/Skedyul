<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE faculty ALTER COLUMN fac_employee_id TYPE VARCHAR(255) USING fac_employee_id::text");
        DB::statement('ALTER TABLE faculty ALTER COLUMN fac_employee_id DROP NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep employee IDs as nullable text so alphanumeric IDs and leading
        // zeroes remain valid if this migration is rolled back.
    }
};
