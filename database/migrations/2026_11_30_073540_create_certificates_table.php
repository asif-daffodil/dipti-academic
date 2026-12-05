<?php

use App\Enums\CertificateStatus;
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
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->string('certificate_number', 64)->unique();
            $table->string('verification_code', 32)->unique();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->foreignId('program_id')->constrained('programs')->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('published_result_snapshot_id')->constrained('published_result_snapshots')->restrictOnDelete();
            $table->string('template_type', 24);
            $table->string('status', 24)->default(CertificateStatus::Valid->value)->index();
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_current')->default(true)->index();

            // Immutable snapshot columns protected by HMAC-SHA256
            $table->string('student_code', 40);
            $table->string('student_name', 150);
            $table->string('program_code', 32);
            $table->string('program_name', 150);
            $table->string('batch_label', 64);
            $table->string('grade', 16);
            $table->string('hmac_sha256', 64);
            $table->string('pdf_sha256', 64);
            $table->string('file_path', 255);
            $table->json('payload');

            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at');

            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();

            $table->foreignId('supersedes_certificate_id')->nullable()->constrained('certificates')->nullOnDelete();
            $table->text('reissue_reason')->nullable();

            $table->unsignedInteger('reprint_count')->default(0);
            $table->timestamp('last_reprinted_at')->nullable();
            $table->timestamps();

            $table->index(['enrollment_id', 'is_current']);
            $table->index(['program_code', 'issued_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
