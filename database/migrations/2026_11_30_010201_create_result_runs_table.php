<?php

use App\Enums\OfferingAssessmentType;
use App\Enums\ResultRunStatus;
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
        Schema::create('result_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->string('assessment_type', 24)->default(OfferingAssessmentType::Final->value);
            $table->foreignId('assessment_scheme_id')->nullable()->constrained('assessment_schemes')->nullOnDelete();
            $table->string('status', 24)->default(ResultRunStatus::Pending->value)->index();
            $table->json('missing_offerings')->nullable();
            $table->json('unapproved_offerings')->nullable();
            $table->json('summary_stats')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['batch_id', 'semester_id', 'assessment_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('result_runs');
    }
};
