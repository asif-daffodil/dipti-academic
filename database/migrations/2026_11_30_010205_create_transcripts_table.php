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
        Schema::create('transcripts', function (Blueprint $table) {
            $table->id();
            $table->string('transcript_number', 32)->unique();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('published_result_snapshot_id')->constrained('published_result_snapshots')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_current')->default(true)->index();
            $table->foreignId('supersedes_transcript_id')->nullable()->constrained('transcripts')->nullOnDelete();
            $table->text('reissue_reason')->nullable();
            $table->string('verification_token', 64)->unique();
            $table->string('file_path', 255);
            $table->string('sha256_hash', 64);
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at');
            $table->json('payload');
            $table->timestamps();

            $table->index(['student_id', 'published_result_snapshot_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transcripts');
    }
};
