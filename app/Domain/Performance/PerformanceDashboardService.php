<?php

namespace App\Domain\Performance;

use App\Enums\ActivitySubmissionStatus;
use App\Enums\ActivityType;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\FollowUpCaseStatus;
use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\FollowUpCase;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\Program;
use App\Models\PublishedResultSnapshot;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PerformanceDashboardService
{
    /**
     * Evaluate risk-flag rule cleanly against configurable attendance & missing-work thresholds.
     *
     * @return array{is_at_risk: bool, low_attendance: bool, missing_work: bool, reasons: list<string>}
     */
    public function evaluateRiskFlag(
        float $attendancePercent,
        int $missingWorkCount,
        float $lowAttendanceThreshold,
        int $minMissingActivities,
        string $logicMode = 'and',
        bool $hasAttendanceSessions = true,
    ): array {
        $lowAttendance = $hasAttendanceSessions && $attendancePercent < $lowAttendanceThreshold;
        $missingWork = $missingWorkCount >= $minMissingActivities;

        $isAtRisk = $logicMode === 'or'
            ? ($lowAttendance || $missingWork)
            : ($lowAttendance && $missingWork);

        $reasons = [];
        if ($lowAttendance) {
            $reasons[] = "Attendance {$attendancePercent}% (< {$lowAttendanceThreshold}%)";
        }
        if ($missingWork) {
            $reasons[] = "{$missingWorkCount} missing/ANS activit".($missingWorkCount === 1 ? 'y' : 'ies');
        }

        return [
            'is_at_risk' => $isAtRisk,
            'low_attendance' => $lowAttendance,
            'missing_work' => $missingWork,
            'reasons' => $reasons,
        ];
    }

    /**
     * Build role-aware KPI cards, shadcn chart datasets, risk-flagged students, and top/bottom performers
     * using indexed set-based SQL aggregates (zero N+1 queries on 3,000+ students).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(User $user, array $filters = []): array
    {
        $setting = InstituteSetting::current();
        $attSettings = $setting->resolvedAttendanceSettings();
        $followupSettings = $setting->resolvedFollowupSettings();
        $activitySettings = $setting->resolvedActivitySettings();

        $role = $user->role;
        $isTeacher = $role === UserRole::Teacher;

        $programId = isset($filters['program_id']) && $filters['program_id'] !== '' ? (int) $filters['program_id'] : null;
        $batchId = isset($filters['batch_id']) && $filters['batch_id'] !== '' ? (int) $filters['batch_id'] : null;
        $offeringId = isset($filters['offering_id']) && $filters['offering_id'] !== '' ? (int) $filters['offering_id'] : null;

        // 1. Resolve scoped offerings in ONE indexed query
        $scopedOfferings = DB::table('offerings as o')
            ->join('batches as b', 'b.id', '=', 'o.batch_id')
            ->join('subjects as subj', 'subj.id', '=', 'o.subject_id')
            ->join('semesters as sem', 'sem.id', '=', 'o.semester_id')
            ->leftJoin('users as t', 't.id', '=', 'o.teacher_id')
            ->leftJoin('assessment_schemes as sch', 'sch.id', '=', 'o.assessment_scheme_id')
            ->whereNull('o.deleted_at')
            ->when($isTeacher, static fn ($q) => $q->where('o.teacher_id', $user->id))
            ->when($offeringId !== null, static fn ($q) => $q->where('o.id', $offeringId))
            ->when($batchId !== null, static fn ($q) => $q->where('o.batch_id', $batchId))
            ->when($programId !== null, static function ($q) use ($programId): void {
                $q->whereExists(static function ($sub) use ($programId): void {
                    $sub->selectRaw('1')
                        ->from('offering_program as op')
                        ->whereColumn('op.offering_id', 'o.id')
                        ->where('op.program_id', $programId);
                });
            })
            ->orderByDesc('o.updated_at')
            ->select([
                'o.id',
                'o.batch_id',
                'o.track_id',
                'o.semester_id',
                'o.teacher_id',
                'o.assessment_type',
                'o.shift',
                'o.marks_workflow_status',
                'b.label as batch_label',
                'b.batch_number',
                'subj.code as subject_code',
                'subj.name as subject_name',
                'sem.name as semester_name',
                'sem.sequence_order as semester_seq',
                't.name as teacher_name',
                'sch.definition as scheme_definition',
            ])
            ->get();

        /** @var list<int> $scopedOfferingIds */
        $scopedOfferingIds = array_values(array_map(static fn (stdClass $o): int => (int) $o->id, $scopedOfferings->all()));
        /** @var list<int> $scopedBatchIds */
        $scopedBatchIds = array_values(array_unique(array_map(static fn (stdClass $o): int => (int) $o->batch_id, $scopedOfferings->all())));

        // 2. Operational summary stats (preserving existing dashboard keys cleanly)
        $stats = $this->buildOperationalStats($user, $isTeacher, $scopedOfferingIds);

        // 3. Recent offerings list (max 8 rows with eager loading)
        $recentOfferings = Offering::query()
            ->main()
            ->with(['batch:id,label', 'subject:id,name', 'semester:id,name', 'teacher:id,name'])
            ->when($isTeacher, static fn ($q) => $q->forTeacher($user))
            ->when($batchId !== null, static fn ($q) => $q->where('batch_id', $batchId))
            ->when($offeringId !== null, static fn ($q) => $q->where('id', $offeringId))
            ->latest('updated_at')
            ->limit(8)
            ->get()
            ->map(static fn (Offering $o): array => [
                'id' => $o->id,
                'batch_label' => $o->batch->label,
                'subject_name' => $o->subject->name,
                'semester_name' => $o->semester->name,
                'assessment_type' => $o->assessment_type->label(),
                'shift' => $o->shift->label(),
                'marks_workflow_status' => $o->marks_workflow_status->value,
                'marks_workflow_label' => $o->marks_workflow_status->label(),
                'teacher_name' => $o->teacher?->name,
            ])
            ->all();

        if ($scopedOfferingIds === []) {
            return [
                'stats' => $stats,
                'recentOfferings' => $recentOfferings,
                'analytics' => $this->emptyAnalytics($role, $followupSettings, $activitySettings),
            ];
        }

        // 4. Attendance & Activity completion per offering (2 indexed aggregate queries)
        $lateFactor = (float) $attSettings['late_credit_factor'];
        $excusedFactor = (float) $attSettings['excused_credit_factor'];

        $attByOffering = DB::table('class_sessions as cs')
            ->join('attendance_records as ar', 'ar.class_session_id', '=', 'cs.id')
            ->whereIn('cs.offering_id', $scopedOfferingIds)
            ->whereIn('cs.status', [ClassSessionStatus::Held->value, ClassSessionStatus::Makeup->value])
            ->groupBy('cs.offering_id')
            ->select('cs.offering_id')
            ->selectRaw(
                "SUM(CASE WHEN ar.status = 'present' THEN ar.credit WHEN ar.status = 'late' THEN ar.credit * ? WHEN ar.status = 'excused' THEN ar.credit * ? ELSE 0 END) as attended_credit",
                [$lateFactor, $excusedFactor],
            )
            ->selectRaw('SUM(cs.session_credit) as possible_credit')
            ->get()
            ->keyBy('offering_id');

        $actByOffering = DB::table('class_activities as ca')
            ->leftJoin('activity_submissions as sub', 'sub.class_activity_id', '=', 'ca.id')
            ->whereIn('ca.offering_id', $scopedOfferingIds)
            ->whereNull('ca.deleted_at')
            ->where('ca.is_published', true)
            ->groupBy('ca.offering_id')
            ->select('ca.offering_id')
            ->selectRaw('COUNT(DISTINCT ca.id) as activities_count')
            ->selectRaw('COUNT(sub.id) as submissions_count')
            ->selectRaw("SUM(CASE WHEN sub.id IS NOT NULL AND sub.status != 'missing' AND sub.is_ans = 0 THEN 1 ELSE 0 END) as completed_count")
            ->selectRaw('SUM(CASE WHEN sub.is_late = 1 THEN 1 ELSE 0 END) as late_count')
            ->selectRaw("SUM(CASE WHEN sub.status = 'missing' OR sub.is_ans = 1 THEN 1 ELSE 0 END) as missing_count")
            ->get()
            ->keyBy('offering_id');

        $explicitCounts = DB::table('enrollment_offering as eo')
            ->join('enrollments as e', 'e.id', '=', 'eo.enrollment_id')
            ->whereIn('eo.offering_id', $scopedOfferingIds)
            ->where('e.status', EnrollmentStatus::Active->value)
            ->whereNull('e.deleted_at')
            ->when($programId !== null, static fn ($q) => $q->where('e.program_id', $programId))
            ->groupBy('eo.offering_id')
            ->select('eo.offering_id')
            ->selectRaw('COUNT(DISTINCT eo.enrollment_id) as cnt')
            ->pluck('cnt', 'eo.offering_id');

        $batchCounts = DB::table('enrollments as e')
            ->whereIn('e.batch_id', $scopedBatchIds)
            ->where('e.status', EnrollmentStatus::Active->value)
            ->whereNull('e.deleted_at')
            ->when($programId !== null, static fn ($q) => $q->where('e.program_id', $programId))
            ->groupBy('e.batch_id')
            ->select('e.batch_id')
            ->selectRaw('COUNT(*) as cnt')
            ->pluck('cnt', 'e.batch_id');

        // 5. Marks trend by offering (1 indexed query)
        $marksByOffering = DB::table('assessment_marks as am')
            ->whereIn('am.offering_id', $scopedOfferingIds)
            ->whereNotNull('am.total_score')
            ->groupBy('am.offering_id')
            ->select('am.offering_id')
            ->selectRaw('COUNT(*) as graded_count')
            ->selectRaw('AVG(am.total_score) as avg_score')
            ->selectRaw('SUM(CASE WHEN am.passed = 1 THEN 1 ELSE 0 END) as passed_count')
            ->get()
            ->keyBy('offering_id');

        $midTermDefRaw = DB::table('assessment_schemes')
            ->where('code', '2026-mid-term')
            ->value('definition');
        $midTermMax = $this->resolveSchemeMax(is_string($midTermDefRaw) ? $midTermDefRaw : null);

        $offeringPerformanceChart = [];
        $marksTrendChart = [];
        $totalAttended = 0.0;
        $totalPossibleAtt = 0.0;
        $totalActCompleted = 0;
        $totalActExpected = 0;
        $marksTrendPercentSum = 0.0;
        $marksTrendSamples = 0;

        foreach ($scopedOfferings as $off) {
            $attRow = $attByOffering->get($off->id);
            $attended = $attRow !== null ? (float) $attRow->attended_credit : 0.0;
            $possibleAtt = $attRow !== null ? (float) $attRow->possible_credit : 0.0;
            $attPct = $possibleAtt > 0.0 ? round(min(100.0, ($attended / $possibleAtt) * 100.0), 1) : 0.0;

            $totalAttended += $attended;
            $totalPossibleAtt += $possibleAtt;

            $actRow = $actByOffering->get($off->id);
            $actCount = $actRow !== null ? (int) $actRow->activities_count : 0;
            $rosterCnt = (int) ($explicitCounts->get($off->id) ?? $batchCounts->get($off->batch_id) ?? 0);
            $expectedSubs = $actCount * $rosterCnt;
            $subsRecorded = $actRow !== null ? (int) $actRow->submissions_count : 0;
            $denom = max($expectedSubs, $subsRecorded);
            $completed = $actRow !== null ? (int) $actRow->completed_count : 0;
            $actPct = $denom > 0 ? round(min(100.0, ($completed / $denom) * 100.0), 1) : 0.0;

            $totalActCompleted += $completed;
            $totalActExpected += $denom;

            $marksRow = $marksByOffering->get($off->id);
            $schemeMax = ($off->assessment_type === OfferingAssessmentType::MidTerm->value && $midTermMax > 0.0)
                ? $midTermMax
                : $this->resolveSchemeMax(is_string($off->scheme_definition) ? $off->scheme_definition : null);
            $avgScore = $marksRow !== null ? (float) $marksRow->avg_score : 0.0;
            $avgMarksPct = ($marksRow !== null && $schemeMax > 0.0)
                ? round(min(100.0, ($avgScore / $schemeMax) * 100.0), 1)
                : 0.0;
            $passRate = ($marksRow !== null && (int) $marksRow->graded_count > 0)
                ? round(((int) $marksRow->passed_count / (int) $marksRow->graded_count) * 100.0, 1)
                : 0.0;

            if ($marksRow !== null && (int) $marksRow->graded_count > 0) {
                $marksTrendPercentSum += $avgMarksPct;
                $marksTrendSamples++;
            }

            $shortLabel = "{$off->subject_code} ({$off->batch_label})";

            if ($possibleAtt > 0.0 || $actCount > 0) {
                $offeringPerformanceChart[] = [
                    'offering_id' => (int) $off->id,
                    'label' => $shortLabel,
                    'attendance' => $attPct,
                    'completion' => $actPct,
                    'marks_avg' => $avgMarksPct,
                ];
            }

            if ($marksRow !== null && (int) $marksRow->graded_count > 0) {
                $marksTrendChart[] = [
                    'offering_id' => (int) $off->id,
                    'semester_seq' => (int) $off->semester_seq,
                    'label' => "{$off->semester_name} · {$off->subject_code}",
                    'average_percent' => $avgMarksPct,
                    'pass_rate' => $passRate,
                    'graded_count' => (int) $marksRow->graded_count,
                ];
            }
        }

        usort($marksTrendChart, static fn (array $a, array $b): int => [$a['semester_seq'], $a['offering_id']] <=> [$b['semester_seq'], $b['offering_id']]);

        // 6. Activity breakdown by type (1 indexed SQL query)
        $activityTypeBreakdown = array_values(DB::table('class_activities as ca')
            ->leftJoin('activity_submissions as sub', 'sub.class_activity_id', '=', 'ca.id')
            ->whereIn('ca.offering_id', $scopedOfferingIds)
            ->whereNull('ca.deleted_at')
            ->where('ca.is_published', true)
            ->groupBy('ca.type')
            ->select('ca.type')
            ->selectRaw('COUNT(DISTINCT ca.id) as activities_count')
            ->selectRaw("SUM(CASE WHEN sub.id IS NOT NULL AND sub.status != 'missing' AND sub.is_ans = 0 THEN 1 ELSE 0 END) as completed_count")
            ->selectRaw('SUM(CASE WHEN sub.is_late = 1 THEN 1 ELSE 0 END) as late_count')
            ->selectRaw("SUM(CASE WHEN sub.status = 'missing' OR sub.is_ans = 1 THEN 1 ELSE 0 END) as missing_count")
            ->get()
            ->map(static function (stdClass $row): array {
                $enum = ActivityType::tryFrom((string) $row->type);

                return [
                    'type' => (string) $row->type,
                    'label' => $enum !== null ? $enum->label() : ucfirst((string) $row->type),
                    'activities_count' => (int) $row->activities_count,
                    'completed_count' => (int) $row->completed_count,
                    'late_count' => (int) $row->late_count,
                    'missing_count' => (int) $row->missing_count,
                ];
            })
            ->all());

        // 7. Coordinator workflow breakdown chart (1 indexed SQL query)
        $workflowBreakdown = array_values(DB::table('offerings')
            ->whereIn('id', $scopedOfferingIds)
            ->whereNull('deleted_at')
            ->groupBy('marks_workflow_status')
            ->select('marks_workflow_status')
            ->selectRaw('COUNT(*) as total')
            ->get()
            ->map(static function (stdClass $row): array {
                $status = MarksWorkflowStatus::tryFrom((string) $row->marks_workflow_status);

                return [
                    'status' => (string) $row->marks_workflow_status,
                    'label' => $status !== null ? $status->label() : ucfirst((string) $row->marks_workflow_status),
                    'count' => (int) $row->total,
                ];
            })
            ->all());

        // 8. Student-level Risk Flags & Top/Bottom Performers in indexed SQL (ZERO N+1 on 3,000 students!)
        [$riskSummary, $topPerformers, $bottomPerformers] = $this->computeStudentRiskAndRankings(
            $scopedOfferingIds,
            $scopedBatchIds,
            $programId,
            $followupSettings,
            $attSettings,
            $activitySettings,
        );

        $overallAttendancePct = $totalPossibleAtt > 0.0 ? round(min(100.0, ($totalAttended / $totalPossibleAtt) * 100.0), 1) : 0.0;
        $overallActivityCompletionPct = $totalActExpected > 0 ? round(min(100.0, ($totalActCompleted / $totalActExpected) * 100.0), 1) : 0.0;
        $overallAvgMarksPct = $marksTrendSamples > 0 ? round($marksTrendPercentSum / $marksTrendSamples, 1) : 0.0;

        $ungradedCount = $isTeacher
            ? (int) DB::table('activity_submissions as sub')
                ->join('class_activities as ca', 'ca.id', '=', 'sub.class_activity_id')
                ->whereIn('ca.offering_id', $scopedOfferingIds)
                ->whereNull('ca.deleted_at')
                ->whereIn('sub.status', [ActivitySubmissionStatus::Submitted->value, ActivitySubmissionStatus::Late->value])
                ->count()
            : 0;

        return [
            'stats' => $stats,
            'recentOfferings' => $recentOfferings,
            'analytics' => [
                'role_view' => $role->value,
                'role_label' => $role->label(),
                'filters' => [
                    'program_id' => $programId !== null ? (string) $programId : '',
                    'batch_id' => $batchId !== null ? (string) $batchId : '',
                    'offering_id' => $offeringId !== null ? (string) $offeringId : '',
                ],
                'kpis' => [
                    'attendance_percent' => $overallAttendancePct,
                    'activity_completion_percent' => $overallActivityCompletionPct,
                    'average_marks_percent' => $overallAvgMarksPct,
                    'risk_flagged_count' => $riskSummary['risk_flagged_count'],
                    'open_followup_cases_count' => $stats['open_followup_cases_count'],
                    'ungraded_submissions_count' => $ungradedCount,
                ],
                'thresholds' => [
                    'low_attendance_percent' => $followupSettings['low_attendance_percent'],
                    'risk_min_missing_activities' => $activitySettings['risk_min_missing_activities'],
                    'risk_logic_mode' => $activitySettings['risk_logic_mode'],
                    'top_bottom_limit' => $activitySettings['top_bottom_limit'],
                ],
                'charts' => [
                    'offering_performance' => array_slice($offeringPerformanceChart, 0, 10),
                    'marks_trend' => array_slice($marksTrendChart, 0, 12),
                    'activity_by_type' => $activityTypeBreakdown,
                    'workflow_status' => $workflowBreakdown,
                ],
                'risk_flags' => $riskSummary['items'],
                'top_performers' => $topPerformers,
                'bottom_performers' => $bottomPerformers,
            ],
        ];
    }

    /**
     * @param  list<int>  $scopedOfferingIds
     * @return array<string, mixed>
     */
    private function buildOperationalStats(User $user, bool $isTeacher, array $scopedOfferingIds): array
    {
        $openFollowUps = FollowUpCase::query()
            ->where('status', '!=', FollowUpCaseStatus::Resolved->value)
            ->when($isTeacher && $scopedOfferingIds !== [], static fn ($q) => $q->whereIn('offering_id', $scopedOfferingIds))
            ->when($isTeacher && $scopedOfferingIds === [], static fn ($q) => $q->whereRaw('1 = 0'))
            ->count();

        if ($isTeacher) {
            return [
                'programs_count' => Program::query()->count(),
                'batches_count' => Batch::query()->count(),
                'students_count' => null,
                'offerings_count' => Offering::query()->main()->forTeacher($user)->count(),
                'pending_verification_count' => Offering::query()
                    ->forTeacher($user)
                    ->where('marks_workflow_status', MarksWorkflowStatus::Draft)
                    ->count(),
                'published_snapshots_count' => 0,
                'transcripts_count' => 0,
                'open_followup_cases_count' => $openFollowUps,
            ];
        }

        return [
            'programs_count' => Program::query()->count(),
            'batches_count' => Batch::query()->count(),
            'students_count' => Student::query()->count(),
            'offerings_count' => Offering::query()->main()->count(),
            'pending_verification_count' => Offering::query()
                ->whereIn('marks_workflow_status', [MarksWorkflowStatus::Submitted, MarksWorkflowStatus::Verified])
                ->count(),
            'published_snapshots_count' => PublishedResultSnapshot::query()->where('is_current', true)->count(),
            'transcripts_count' => Transcript::query()->where('is_current', true)->count(),
            'open_followup_cases_count' => $openFollowUps,
        ];
    }

    /**
     * Compute at-risk student rows, exact total risk count, and top/bottom performers in SQL (no N+1).
     *
     * @param  list<int>  $scopedOfferingIds
     * @param  list<int>  $scopedBatchIds
     * @param  array<string, mixed>  $followupSettings
     * @param  array<string, mixed>  $attSettings
     * @param  array<string, mixed>  $activitySettings
     * @return array{
     *     0: array{risk_flagged_count: int, items: list<array<string, mixed>>},
     *     1: list<array<string, mixed>>,
     *     2: list<array<string, mixed>>
     * }
     */
    private function computeStudentRiskAndRankings(
        array $scopedOfferingIds,
        array $scopedBatchIds,
        ?int $programId,
        array $followupSettings,
        array $attSettings,
        array $activitySettings,
    ): array {
        $lateFactor = (float) $attSettings['late_credit_factor'];
        $excusedFactor = (float) $attSettings['excused_credit_factor'];
        $lowAttThreshold = (float) $followupSettings['low_attendance_percent'];
        $minMissing = (int) $activitySettings['risk_min_missing_activities'];
        $logicMode = (string) $activitySettings['risk_logic_mode'];
        $attWeight = (float) $activitySettings['participation_attendance_weight'];
        $actWeight = (float) $activitySettings['participation_activity_weight'];
        $marksWeight = (float) $activitySettings['composite_marks_weight'];
        $partWeight = (float) $activitySettings['composite_participation_weight'];
        $limit = (int) $activitySettings['top_bottom_limit'];

        $attSub = DB::table('attendance_records as ar')
            ->join('class_sessions as cs', 'cs.id', '=', 'ar.class_session_id')
            ->whereIn('cs.offering_id', $scopedOfferingIds)
            ->whereIn('cs.status', [ClassSessionStatus::Held->value, ClassSessionStatus::Makeup->value])
            ->groupBy('ar.enrollment_id')
            ->select('ar.enrollment_id')
            ->selectRaw('COUNT(*) as held_sessions')
            ->selectRaw(
                "SUM(CASE WHEN ar.status = 'present' THEN ar.credit WHEN ar.status = 'late' THEN ar.credit * ? WHEN ar.status = 'excused' THEN ar.credit * ? ELSE 0 END) as attended_credit",
                [$lateFactor, $excusedFactor],
            )
            ->selectRaw('SUM(cs.session_credit) as possible_credit');

        $nowStr = now()->toDateTimeString();

        $actSub = DB::table('activity_submissions as sub')
            ->join('class_activities as ca', 'ca.id', '=', 'sub.class_activity_id')
            ->whereIn('ca.offering_id', $scopedOfferingIds)
            ->whereNull('ca.deleted_at')
            ->where('ca.is_published', true)
            ->groupBy('sub.enrollment_id')
            ->select('sub.enrollment_id')
            ->selectRaw("SUM(CASE WHEN sub.status = 'missing' OR sub.is_ans = 1 THEN 1 ELSE 0 END) as explicit_missing_count")
            ->selectRaw(
                "SUM(CASE WHEN ca.due_at IS NOT NULL AND ca.due_at < ? AND sub.status != 'missing' AND sub.is_ans = 0 THEN 1 ELSE 0 END) as past_due_completed",
                [$nowStr],
            )
            ->selectRaw(
                "SUM(CASE WHEN (ca.due_at IS NULL OR ca.due_at >= ?) AND (sub.status = 'missing' OR sub.is_ans = 1) THEN 1 ELSE 0 END) as future_explicit_missing",
                [$nowStr],
            )
            ->selectRaw('SUM(CASE WHEN sub.is_late = 1 THEN 1 ELSE 0 END) as late_count')
            ->selectRaw("SUM(CASE WHEN sub.status != 'missing' AND sub.is_ans = 0 THEN 1 ELSE 0 END) as completed_count")
            ->selectRaw("SUM(CASE WHEN sub.status = 'graded' AND sub.marks_obtained IS NOT NULL THEN sub.marks_obtained ELSE 0 END) as earned_marks")
            ->selectRaw("SUM(CASE WHEN sub.status = 'graded' AND sub.marks_obtained IS NOT NULL THEN ca.max_marks ELSE 0 END) as graded_max_marks");

        // Past-due published activities per enrollment (honoring explicit enrollment_offering links or batch+track matching)
        $pastDueSub = DB::table('enrollments as ep')
            ->join('offerings as op', static function ($j): void {
                $j->on('op.batch_id', '=', 'ep.batch_id')
                    ->whereNull('op.deleted_at')
                    ->where(static function ($w): void {
                        $w->whereNull('op.track_id')
                            ->orWhereColumn('op.track_id', 'ep.track_id');
                    });
            })
            ->join('class_activities as ca_pd', 'ca_pd.offering_id', '=', 'op.id')
            ->whereIn('op.id', $scopedOfferingIds)
            ->whereNull('ca_pd.deleted_at')
            ->where('ca_pd.is_published', true)
            ->whereNotNull('ca_pd.due_at')
            ->where('ca_pd.due_at', '<', $nowStr)
            ->where(static function ($w): void {
                $w->whereNotExists(static function ($ex): void {
                    $ex->selectRaw('1')
                        ->from('enrollment_offering as eo')
                        ->whereColumn('eo.offering_id', 'op.id');
                })->orWhereExists(static function ($ex): void {
                    $ex->selectRaw('1')
                        ->from('enrollment_offering as eo')
                        ->whereColumn('eo.offering_id', 'op.id')
                        ->whereColumn('eo.enrollment_id', 'ep.id');
                });
            })
            ->groupBy('ep.id')
            ->select('ep.id as enrollment_id')
            ->selectRaw('COUNT(DISTINCT ca_pd.id) as past_due_expected');

        $markSub = DB::table('assessment_marks as am')
            ->whereIn('am.offering_id', $scopedOfferingIds)
            ->whereNotNull('am.total_score')
            ->groupBy('am.enrollment_id')
            ->select('am.enrollment_id')
            ->selectRaw('AVG(am.total_score) as avg_mark_score');

        $baseQuery = DB::table('enrollments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->join('batches as b', 'b.id', '=', 'e.batch_id')
            ->join('programs as p', 'p.id', '=', 'e.program_id')
            ->leftJoinSub($attSub, 'att', static fn ($j) => $j->on('att.enrollment_id', '=', 'e.id'))
            ->leftJoinSub($actSub, 'act', static fn ($j) => $j->on('act.enrollment_id', '=', 'e.id'))
            ->leftJoinSub($pastDueSub, 'pd', static fn ($j) => $j->on('pd.enrollment_id', '=', 'e.id'))
            ->leftJoinSub($markSub, 'mk', static fn ($j) => $j->on('mk.enrollment_id', '=', 'e.id'))
            ->whereIn('e.batch_id', $scopedBatchIds)
            ->where('e.status', EnrollmentStatus::Active->value)
            ->whereNull('e.deleted_at')
            ->whereNull('s.deleted_at')
            ->when($programId !== null, static fn ($q) => $q->where('e.program_id', $programId))
            ->where(static function ($q): void {
                $q->where('att.held_sessions', '>', 0)
                    ->orWhere('act.explicit_missing_count', '>', 0)
                    ->orWhere('act.completed_count', '>', 0)
                    ->orWhere('pd.past_due_expected', '>', 0)
                    ->orWhereNotNull('mk.avg_mark_score');
            });

        $applyRiskWhere = static function (Builder $query) use ($logicMode, $lowAttThreshold, $minMissing): void {
            $lowAttSql = 'COALESCE(att.held_sessions, 0) > 0 AND ((COALESCE(att.attended_credit, 0) * 100.0) / NULLIF(att.possible_credit, 0)) < ?';
            $missingSql = '((CASE WHEN COALESCE(pd.past_due_expected, 0) > COALESCE(act.past_due_completed, 0) THEN (COALESCE(pd.past_due_expected, 0) - COALESCE(act.past_due_completed, 0)) ELSE 0 END) + COALESCE(act.future_explicit_missing, 0)) >= ?';

            if ($logicMode === 'or') {
                $query->where(static function (Builder $w) use ($lowAttSql, $missingSql, $lowAttThreshold, $minMissing): void {
                    $w->whereRaw($lowAttSql, [$lowAttThreshold])
                        ->orWhereRaw($missingSql, [$minMissing]);
                });
            } else {
                $query->whereRaw($lowAttSql, [$lowAttThreshold])
                    ->whereRaw($missingSql, [$minMissing]);
            }
        };

        $riskCountQuery = clone $baseQuery;
        $applyRiskWhere($riskCountQuery);
        $riskCount = $riskCountQuery->count();

        $riskRowsQuery = clone $baseQuery;
        $applyRiskWhere($riskRowsQuery);

        $riskRows = array_values($riskRowsQuery
            ->select([
                'e.id as enrollment_id',
                's.id as student_id',
                's.student_code',
                's.name as student_name',
                'b.label as batch_label',
                'p.code as program_code',
                'mk.avg_mark_score',
            ])
            ->selectRaw('CASE WHEN COALESCE(att.held_sessions, 0) > 0 THEN 1 ELSE 0 END as has_attendance')
            ->selectRaw('CASE WHEN COALESCE(att.possible_credit, 0) > 0 THEN ROUND((COALESCE(att.attended_credit, 0) * 100.0) / NULLIF(att.possible_credit, 0), 1) ELSE 100.0 END as attendance_percent')
            ->selectRaw('((CASE WHEN COALESCE(pd.past_due_expected, 0) > COALESCE(act.past_due_completed, 0) THEN (COALESCE(pd.past_due_expected, 0) - COALESCE(act.past_due_completed, 0)) ELSE 0 END) + COALESCE(act.future_explicit_missing, 0)) as missing_count')
            ->selectRaw('COALESCE(act.late_count, 0) as late_count')
            ->selectRaw('CASE WHEN COALESCE(act.graded_max_marks, 0) > 0 THEN ROUND((COALESCE(act.earned_marks, 0) * 100.0) / NULLIF(act.graded_max_marks, 0), 1) ELSE NULL END as activity_score_percent')
            ->orderByRaw('missing_count DESC')
            ->orderByRaw('attendance_percent ASC')
            ->limit(15)
            ->get()
            ->map(function (stdClass $r) use ($lowAttThreshold, $minMissing, $logicMode): array {
                $eval = $this->evaluateRiskFlag(
                    attendancePercent: (float) $r->attendance_percent,
                    missingWorkCount: (int) $r->missing_count,
                    lowAttendanceThreshold: $lowAttThreshold,
                    minMissingActivities: $minMissing,
                    logicMode: $logicMode,
                    hasAttendanceSessions: (bool) $r->has_attendance,
                );

                return [
                    'enrollment_id' => (int) $r->enrollment_id,
                    'student_id' => (int) $r->student_id,
                    'student_code' => (string) $r->student_code,
                    'student_name' => (string) $r->student_name,
                    'batch_label' => (string) $r->batch_label,
                    'program_code' => (string) $r->program_code,
                    'attendance_percent' => (float) $r->attendance_percent,
                    'has_attendance' => (bool) $r->has_attendance,
                    'missing_count' => (int) $r->missing_count,
                    'late_count' => (int) $r->late_count,
                    'activity_score_percent' => $r->activity_score_percent !== null ? (float) $r->activity_score_percent : null,
                    'avg_mark_score' => $r->avg_mark_score !== null ? round((float) $r->avg_mark_score, 1) : null,
                    'reasons' => $eval['reasons'],
                ];
            })
            ->all());

        // Top & Bottom performers using configured weights (zero hardcoded numbers)
        $weightDenom = ($attWeight + $actWeight) > 0.0 ? ($attWeight + $actWeight) : 1.0;
        $compositeDenom = ($marksWeight + $partWeight) > 0.0 ? ($marksWeight + $partWeight) : 1.0;

        $attExprSql = 'CASE WHEN COALESCE(att.possible_credit, 0) > 0 THEN ((COALESCE(att.attended_credit, 0) * 100.0) / NULLIF(att.possible_credit, 0)) ELSE 100.0 END';
        $actExprSql = 'CASE WHEN COALESCE(act.graded_max_marks, 0) > 0 THEN ((COALESCE(act.earned_marks, 0) * 100.0) / NULLIF(act.graded_max_marks, 0)) ELSE 100.0 END';
        $partExprSql = "((({$attExprSql}) * ?) + (({$actExprSql}) * ?)) / ?";
        $compositeSql = "ROUND(CASE WHEN mk.avg_mark_score IS NOT NULL THEN (((mk.avg_mark_score * ?) + (({$partExprSql}) * ?)) / ?) ELSE ({$partExprSql}) END, 1) as composite_score";

        $rankingBase = (clone $baseQuery)
            ->select([
                'e.id as enrollment_id',
                's.id as student_id',
                's.student_code',
                's.name as student_name',
                'b.label as batch_label',
                'p.code as program_code',
                'mk.avg_mark_score',
            ])
            ->selectRaw('CASE WHEN COALESCE(att.held_sessions, 0) > 0 THEN 1 ELSE 0 END as has_attendance')
            ->selectRaw('CASE WHEN COALESCE(att.possible_credit, 0) > 0 THEN ROUND((COALESCE(att.attended_credit, 0) * 100.0) / NULLIF(att.possible_credit, 0), 1) ELSE 100.0 END as attendance_percent')
            ->selectRaw('COALESCE(act.completed_count, 0) as completed_count')
            ->selectRaw('((CASE WHEN COALESCE(pd.past_due_expected, 0) > COALESCE(act.past_due_completed, 0) THEN (COALESCE(pd.past_due_expected, 0) - COALESCE(act.past_due_completed, 0)) ELSE 0 END) + COALESCE(act.future_explicit_missing, 0)) as missing_count')
            ->selectRaw('CASE WHEN COALESCE(act.graded_max_marks, 0) > 0 THEN ROUND((COALESCE(act.earned_marks, 0) * 100.0) / NULLIF(act.graded_max_marks, 0), 1) ELSE NULL END as activity_score_percent')
            ->selectRaw(
                $compositeSql,
                [
                    $marksWeight,
                    $attWeight,
                    $actWeight,
                    $weightDenom,
                    $partWeight,
                    $compositeDenom,
                    $attWeight,
                    $actWeight,
                    $weightDenom,
                ],
            );

        $mapRanking = static fn (stdClass $r): array => [
            'enrollment_id' => (int) $r->enrollment_id,
            'student_id' => (int) $r->student_id,
            'student_code' => (string) $r->student_code,
            'student_name' => (string) $r->student_name,
            'batch_label' => (string) $r->batch_label,
            'program_code' => (string) $r->program_code,
            'attendance_percent' => (float) $r->attendance_percent,
            'has_attendance' => (bool) $r->has_attendance,
            'completed_count' => (int) $r->completed_count,
            'missing_count' => (int) $r->missing_count,
            'activity_score_percent' => $r->activity_score_percent !== null ? (float) $r->activity_score_percent : null,
            'avg_mark_score' => $r->avg_mark_score !== null ? round((float) $r->avg_mark_score, 1) : null,
            'composite_score' => (float) $r->composite_score,
        ];

        $topPerformers = array_values((clone $rankingBase)
            ->orderByDesc('composite_score')
            ->orderBy('s.student_code')
            ->limit($limit)
            ->get()
            ->map($mapRanking)
            ->all());

        $bottomPerformers = array_values((clone $rankingBase)
            ->orderBy('composite_score')
            ->orderByDesc('missing_count')
            ->orderBy('s.student_code')
            ->limit($limit)
            ->get()
            ->map($mapRanking)
            ->all());

        return [
            ['risk_flagged_count' => $riskCount, 'items' => $riskRows],
            $topPerformers,
            $bottomPerformers,
        ];
    }

    /**
     * Resolve scheme total max marks from DB-stored scheme JSON definition.
     */
    private function resolveSchemeMax(?string $definitionJson): float
    {
        if ($definitionJson === null || $definitionJson === '') {
            return 0.0;
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($definitionJson, true);
        if (! is_array($decoded)) {
            return 0.0;
        }

        if (isset($decoded['overall_rules']['subject_max']) && is_numeric($decoded['overall_rules']['subject_max'])) {
            return max(0.0, (float) $decoded['overall_rules']['subject_max']);
        }

        if (isset($decoded['scale']) && is_numeric($decoded['scale'])) {
            return max(0.0, (float) $decoded['scale']);
        }

        return 0.0;
    }

    /**
     * @param  array<string, mixed>  $followupSettings
     * @param  array<string, mixed>  $activitySettings
     * @return array<string, mixed>
     */
    private function emptyAnalytics(UserRole $role, array $followupSettings, array $activitySettings): array
    {
        return [
            'role_view' => $role->value,
            'role_label' => $role->label(),
            'filters' => [
                'program_id' => '',
                'batch_id' => '',
                'offering_id' => '',
            ],
            'kpis' => [
                'attendance_percent' => 0.0,
                'activity_completion_percent' => 0.0,
                'average_marks_percent' => 0.0,
                'risk_flagged_count' => 0,
                'open_followup_cases_count' => 0,
                'ungraded_submissions_count' => 0,
            ],
            'thresholds' => [
                'low_attendance_percent' => $followupSettings['low_attendance_percent'],
                'risk_min_missing_activities' => $activitySettings['risk_min_missing_activities'],
                'risk_logic_mode' => $activitySettings['risk_logic_mode'],
                'top_bottom_limit' => $activitySettings['top_bottom_limit'],
            ],
            'charts' => [
                'offering_performance' => [],
                'marks_trend' => [],
                'activity_by_type' => [],
                'workflow_status' => [],
            ],
            'risk_flags' => [],
            'top_performers' => [],
            'bottom_performers' => [],
        ];
    }
}
