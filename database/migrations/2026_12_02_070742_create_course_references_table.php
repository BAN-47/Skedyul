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
        Schema::create('course_references', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained('course', 'course_id')->onDelete('cascade');
            $table->foreignUuid('dept_id')->constrained('department', 'dept_id')->onDelete('cascade');
            $table->unsignedSmallInteger('semester');
            $table->unsignedSmallInteger('year_level');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_references');
    }
};
