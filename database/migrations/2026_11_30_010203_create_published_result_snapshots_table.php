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
        Schema::create('published_result_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('result_run_id')->constrained('result_runs')->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->string('assessment_type', 24);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_current')->default(true)->index();
            $table->json('scheme_snapshots');
            $table->json('payload');
            $table->text('republish_reason')->nullable();
            $table->foreignId('supersedes_snapshot_id')->nullable()->constrained('published_result_snapshots')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
            $table->timestamps();

            $table->unique(['batch_id', 'semester_id', 'program_id', 'assessment_type', 'version'], 'pub_snapshot_scope_ver_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('published_result_snapshots');
    }
};
