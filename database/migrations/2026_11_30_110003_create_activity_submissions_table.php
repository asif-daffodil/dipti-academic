<?php

use App\Enums\ActivitySubmissionStatus;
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
        Schema::create('activity_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_activity_id')->constrained('class_activities')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->string('status', 24)->default(ActivitySubmissionStatus::Submitted->value);
            $table->boolean('is_late')->default(false);
            $table->boolean('is_ans')->default(false);
            $table->dateTime('submitted_at')->nullable();
            $table->decimal('marks_obtained', 8, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();

            $table->unique(['class_activity_id', 'enrollment_id'], 'activity_submissions_activity_enrollment_unique');
            $table->index(['enrollment_id', 'status', 'is_ans'], 'activity_submissions_enrollment_status_idx');
            $table->index(['class_activity_id', 'status', 'is_late'], 'activity_submissions_activity_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_submissions');
    }
};
