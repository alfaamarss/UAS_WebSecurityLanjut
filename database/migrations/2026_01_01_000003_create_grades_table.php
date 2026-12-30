<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('academic_period_id')->constrained('academic_periods')->restrictOnDelete();
            $table->decimal('score', 5, 2);
            $table->string('letter_grade', 3);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'course_id', 'academic_period_id'], 'grades_student_course_period_unique');
            $table->index(['course_id', 'academic_period_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grades');
    }
};
