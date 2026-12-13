<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The courses running in a batch, starting with the ones its students and classes already use.
     */
    public function up(): void
    {
        Schema::create('batch_program', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['batch_id', 'program_id']);
        });

        $fromStudents = DB::table('enrollments')->distinct()->get(['batch_id', 'program_id']);
        $fromClasses = DB::table('offering_program')
            ->join('offerings', 'offerings.id', '=', 'offering_program.offering_id')
            ->whereNull('offerings.deleted_at')
            ->distinct()
            ->get(['offerings.batch_id', 'offering_program.program_id']);

        foreach ($fromStudents->concat($fromClasses)->unique(fn (object $row): string => "{$row->batch_id}-{$row->program_id}") as $row) {
            DB::table('batch_program')->insert([...(array) $row, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('batch_program');
    }
};
