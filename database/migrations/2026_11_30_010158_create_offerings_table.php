<?php

use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\OfferingShift;
use App\Enums\OfferingStatus;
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
        Schema::create('offerings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('track_id')->nullable()->constrained('tracks')->nullOnDelete();
            $table->foreignId('assessment_scheme_id')->nullable()->constrained('assessment_schemes')->nullOnDelete();
            $table->string('scheme_variant', 64)->nullable();
            $table->string('assessment_type', 24)->default(OfferingAssessmentType::Final->value)->index();
            $table->string('shift', 24)->default(OfferingShift::Afternoon->value);
            $table->string('schedule', 150)->nullable();
            $table->string('room', 64)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('course_duration', 64)->nullable();
            $table->string('class_duration', 64)->nullable();
            $table->string('status', 24)->default(OfferingStatus::Active->value)->index();
            $table->string('marks_workflow_status', 24)->default(MarksWorkflowStatus::Draft->value)->index();
            $table->timestamp('marks_submitted_at')->nullable();
            $table->timestamp('marks_verified_at')->nullable();
            $table->timestamp('marks_approved_at')->nullable();
            $table->timestamp('marks_locked_at')->nullable();
            $table->text('workflow_comment')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('offering_program', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offering_id')->constrained('offerings')->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['offering_id', 'program_id']);
        });

        Schema::create('enrollment_offering', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offering_id')->constrained('offerings')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->string('status', 24)->default('enrolled');
            $table->timestamps();

            $table->unique(['offering_id', 'enrollment_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enrollment_offering');
        Schema::dropIfExists('offering_program');
        Schema::dropIfExists('offerings');
    }
};
