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
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->index(['batch_id', 'status'], 'enrollments_batch_status_idx');
        });

        Schema::table('assessment_marks', function (Blueprint $table): void {
            $table->index(['enrollment_id', 'offering_id'], 'assessment_marks_enrollment_offering_idx');
            $table->index(['offering_id', 'passed', 'total_score'], 'assessment_marks_offering_score_idx');
        });

        Schema::table('class_sessions', function (Blueprint $table): void {
            $table->index(['offering_id', 'status', 'session_date'], 'class_sessions_offering_status_date_idx');
        });

        Schema::table('offerings', function (Blueprint $table): void {
            $table->index(['teacher_id', 'status'], 'offerings_teacher_status_idx');
            $table->index(['batch_id', 'semester_id'], 'offerings_batch_semester_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('offerings', function (Blueprint $table): void {
            $table->dropIndex('offerings_teacher_status_idx');
            $table->dropIndex('offerings_batch_semester_idx');
        });

        Schema::table('class_sessions', function (Blueprint $table): void {
            $table->dropIndex('class_sessions_offering_status_date_idx');
        });

        Schema::table('assessment_marks', function (Blueprint $table): void {
            $table->dropIndex('assessment_marks_enrollment_offering_idx');
            $table->dropIndex('assessment_marks_offering_score_idx');
        });

        Schema::table('enrollments', function (Blueprint $table): void {
            $table->dropIndex('enrollments_batch_status_idx');
        });
    }
};
