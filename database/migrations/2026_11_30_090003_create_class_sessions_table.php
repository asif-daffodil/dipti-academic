<?php

use App\Enums\ClassSessionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offering_id')->constrained('offerings')->cascadeOnDelete();
            $table->date('session_date')->index();
            $table->unsignedInteger('session_number');
            $table->unsignedInteger('duration_minutes')->default(120);
            $table->string('topic', 255)->nullable();
            $table->string('status', 24)->default(ClassSessionStatus::Held->value)->index();
            $table->decimal('session_credit', 6, 2)->default(1.00);
            $table->timestamp('marked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['offering_id', 'session_number']);
            $table->index(['offering_id', 'session_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_sessions');
    }
};
