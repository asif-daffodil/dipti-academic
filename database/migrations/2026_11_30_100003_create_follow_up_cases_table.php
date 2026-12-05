<?php

use App\Enums\FollowUpCaseStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->foreignId('offering_id')->nullable()->constrained('offerings')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default(FollowUpCaseStatus::Open->value)->index();
            $table->string('trigger_type', 32)->default('manual')->index();
            $table->unsignedInteger('absent_count')->default(0);
            $table->date('last_absent_date')->nullable();
            $table->date('next_action_date')->nullable()->index();
            $table->string('summary_note', 500)->nullable();
            $table->timestamp('opened_at')->index();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_reason', 255)->nullable();
            $table->boolean('auto_closed')->default(false);
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'status']);
            $table->index(['assigned_to', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_cases');
    }
};
