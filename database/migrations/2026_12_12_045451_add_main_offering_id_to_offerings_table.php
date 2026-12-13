<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A class is one main row (attendance + Final sheet) with an optional linked Mid sheet.
     */
    public function up(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            $table->foreignId('main_offering_id')->nullable()->after('id')
                ->constrained('offerings')->cascadeOnDelete();
        });

        $this->linkExistingMidSheets();
    }

    public function down(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('main_offering_id');
        });
    }

    /**
     * Attach every stand-alone Mid row to its Final row, creating the Final row when it does not exist.
     */
    private function linkExistingMidSheets(): void
    {
        $finalSchemeId = DB::table('assessment_schemes')
            ->where('code', '2026-component')
            ->where('is_active', true)
            ->orderByDesc('version')
            ->value('id');

        $midSheets = DB::table('offerings')
            ->where('assessment_type', 'mid_term')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();

        foreach ($midSheets as $mid) {
            $mainId = DB::table('offerings as main')
                ->where('main.assessment_type', 'final')
                ->where('main.batch_id', $mid->batch_id)
                ->where('main.subject_id', $mid->subject_id)
                ->where('main.semester_id', $mid->semester_id)
                ->where('main.teacher_id', $mid->teacher_id)
                ->where('main.shift', $mid->shift)
                ->whereNull('main.deleted_at')
                ->whereNotExists(fn ($query) => $query
                    ->from('offerings as linked')
                    ->whereColumn('linked.main_offering_id', 'main.id'))
                ->value('main.id');

            $mainId ??= $this->createMainRowFor((array) $mid, $finalSchemeId);

            foreach (['class_sessions', 'class_activities', 'follow_up_cases'] as $table) {
                $alreadyOnMain = $table === 'class_sessions'
                    && DB::table($table)->where('offering_id', $mainId)->exists();

                if (! $alreadyOnMain) {
                    DB::table($table)->where('offering_id', $mid->id)->update(['offering_id' => $mainId]);
                }
            }

            DB::table('offerings')->where('id', $mid->id)->update(['main_offering_id' => $mainId]);
        }
    }

    /**
     * @param  array<string, mixed>  $mid
     */
    private function createMainRowFor(array $mid, mixed $finalSchemeId): int
    {
        $mainId = DB::table('offerings')->insertGetId([
            ...array_diff_key($mid, ['id' => true]),
            'assessment_type' => 'final',
            'assessment_scheme_id' => $finalSchemeId ?? $mid['assessment_scheme_id'],
            'scheme_variant' => null,
            'marks_workflow_status' => 'draft',
            'marks_submitted_at' => null,
            'marks_verified_at' => null,
            'marks_approved_at' => null,
            'marks_locked_at' => null,
            'workflow_comment' => null,
        ]);

        foreach (['offering_program', 'enrollment_offering'] as $pivot) {
            foreach (DB::table($pivot)->where('offering_id', $mid['id'])->get() as $link) {
                DB::table($pivot)->insert([
                    ...array_diff_key((array) $link, ['id' => true]),
                    'offering_id' => $mainId,
                ]);
            }
        }

        return $mainId;
    }
};
