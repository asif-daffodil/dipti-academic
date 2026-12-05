<?php

use App\Enums\ActivityType;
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
        Schema::create('class_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offering_id')->constrained('offerings')->cascadeOnDelete();
            $table->string('type', 32)->default(ActivityType::Assignment->value);
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->decimal('max_marks', 8, 2);
            $table->boolean('is_published')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['offering_id', 'due_at'], 'class_activities_offering_due_idx');
            $table->index(['offering_id', 'type'], 'class_activities_offering_type_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('class_activities');
    }
};
