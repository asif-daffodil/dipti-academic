<?php

use App\Enums\AccountsStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudyMode;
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
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('program_id')->constrained('programs')->restrictOnDelete();
            $table->foreignId('track_id')->nullable()->constrained('tracks')->nullOnDelete();
            $table->string('status', 24)->default(EnrollmentStatus::Active->value)->index();
            $table->string('study_mode', 24)->default(StudyMode::Physical->value);
            $table->string('accounts_status', 32)->default(AccountsStatus::Clear->value);
            $table->foreignId('transferred_from_enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->foreignId('transferred_to_enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->foreignId('transferred_from_batch_id')->nullable()->constrained('batches')->nullOnDelete();
            $table->foreignId('transferred_to_batch_id')->nullable()->constrained('batches')->nullOnDelete();
            $table->date('enrolled_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->string('status_reason', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['student_id', 'batch_id', 'program_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
