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
        Schema::create('assessment_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offering_id')->constrained('offerings')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->json('component_scores');
            $table->string('status_code', 16)->nullable();
            $table->decimal('attendance_auto_score', 6, 2)->nullable();
            $table->text('attendance_override_reason')->nullable();
            $table->json('computed_result')->nullable();
            $table->decimal('total_score', 6, 2)->nullable();
            $table->string('grade', 16)->nullable();
            $table->boolean('passed')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['offering_id', 'enrollment_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assessment_marks');
    }
};
