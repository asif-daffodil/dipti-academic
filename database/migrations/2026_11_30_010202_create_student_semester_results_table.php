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
        Schema::create('student_semester_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('result_run_id')->constrained('result_runs')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->json('subject_results');
            $table->decimal('grand_total', 8, 2)->default(0);
            $table->decimal('max_total', 8, 2)->default(0);
            $table->decimal('average', 7, 3)->default(0);
            $table->string('grade', 16);
            $table->boolean('passed')->default(false);
            $table->string('status_code', 16)->nullable();
            $table->json('reasons')->nullable();
            $table->timestamps();

            $table->unique(['result_run_id', 'enrollment_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_semester_results');
    }
};
