<?php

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
        Schema::create('bulk_certificate_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('published_result_snapshot_id')->constrained('published_result_snapshots')->cascadeOnDelete();
            $table->string('status', 24)->default(ResultRunStatus::Pending->value)->index();
            $table->string('zip_path', 255)->nullable();
            $table->unsignedInteger('certificate_count')->default(0);
            $table->text('error_message')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bulk_certificate_exports');
    }
};
