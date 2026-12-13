<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The subjects of a course, by semester. Courses that already have classes start with the
     * subjects of those classes.
     */
    public function up(): void
    {
        Schema::create('program_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['program_id', 'subject_id', 'semester_id']);
        });

        $existing = DB::table('offering_program')
            ->join('offerings', 'offerings.id', '=', 'offering_program.offering_id')
            ->whereNull('offerings.deleted_at')
            ->whereNull('offerings.main_offering_id')
            ->distinct()
            ->get(['offering_program.program_id', 'offerings.subject_id', 'offerings.semester_id']);

        foreach ($existing as $row) {
            DB::table('program_subjects')->insert([...(array) $row, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('program_subjects');
    }
};
