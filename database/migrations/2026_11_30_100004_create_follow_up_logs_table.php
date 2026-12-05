<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follow_up_case_id')->constrained('follow_up_cases')->cascadeOnDelete();
            $table->date('logged_at')->nullable()->index();
            $table->string('outcome_code', 16)->nullable()->index();
            $table->text('remarks');
            $table->date('next_action_date')->nullable();
            $table->string('contacted_phone', 32)->nullable();
            $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 24)->default('manual');
            $table->string('source_sheet', 120)->nullable();
            $table->timestamps();

            $table->index(['follow_up_case_id', 'logged_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_logs');
    }
};
