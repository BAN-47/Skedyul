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
        Schema::table('faculty', function (Blueprint $table) {
            DB::statement('ALTER TABLE faculty MODIFY COLUMN fac_employee_id INT(255) NOT NULL');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('faculty', function (Blueprint $table) {
            DB::statement('ALTER TABLE faculty MODIFY COLUMN fac_employee_id VARCHAR(255) NOT NULL');
        });
    }
};
