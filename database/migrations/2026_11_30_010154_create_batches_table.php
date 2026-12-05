<?php

use App\Enums\BatchStatus;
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
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('batch_number')->unique();
            $table->string('label', 64);
            $table->unsignedSmallInteger('intake_year')->nullable();
            $table->unsignedTinyInteger('intake_month')->nullable();
            $table->date('started_on')->nullable();
            $table->string('status', 24)->default(BatchStatus::Ongoing->value)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};
