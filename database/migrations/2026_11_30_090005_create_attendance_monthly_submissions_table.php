<?php

use App\Enums\MonthlySubmissionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_monthly_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offering_id')->constrained('offerings')->cascadeOnDelete();
            $table->string('year_month', 7)->index();
            $table->date('due_date');
            $table->string('status', 24)->default(MonthlySubmissionStatus::Open->value)->index();
            $table->boolean('is_locked')->default(false)->index();
            $table->boolean('is_late')->default(false);
            $table->unsignedInteger('days_late')->default(0);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('unlocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('unlocked_at')->nullable();
            $table->string('unlock_reason', 500)->nullable();
            $table->json('summary_payload')->nullable();
            $table->timestamps();

            $table->unique(['offering_id', 'year_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_monthly_submissions');
    }
};
