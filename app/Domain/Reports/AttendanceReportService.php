<?php

namespace App\Domain\Reports;

use App\Domain\Attendance\AttendanceMarksCalculator;
use App\Domain\Attendance\OfferingAttendanceCountersService;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\FollowUpCaseStatus;
use App\Enums\MonthlySubmissionStatus;
use App\Enums\UserRole;
use App\Models\AttendanceMonthlySubmission;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\FollowUpCase;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

final class AttendanceReportService
{
    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly OfferingAttendanceCountersService $countersService,
        private readonly AttendanceMarksCalculator $calculator,
    ) {}

    /**
     * Build unified attendance, threshold, compliance, and absent reports from multi-dimensional filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters, ?User $actingUser = null): array
    {
        $settings = InstituteSetting::current();
        $attSettings = $settings->resolvedAttendanceSettings();
        $followupSettings = $settings->resolvedFollowupSettings();

        $programId = isset($filters['program_id']) && $filters['program_id'] !== '' ? (int) $filters['program_id'] : null;
        $batchId = isset($filters['batch_id']) && $filters['batch_id'] !== '' ? (int) $filters['batch_id'] : null;
        $offeringId = isset($filters['offering_id']) && $filters['offering_id'] !== '' ? (int) $filters['offering_id'] : null;
        $teacherId = isset($filters['teacher_id']) && $filters['teacher_id'] !== '' ? (int) $filters['teacher_id'] : null;
        $dateFrom = isset($filters['date_from']) && trim((string) $filters['date_from']) !== '' ? trim((string) $filters['date_from']) : null;
        $dateTo = isset($filters['date_to']) && trim((string) $filters['date_to']) !== '' ? trim((string) $filters['date_to']) : null;
        $shift = isset($filters['shift']) && trim((string) $filters['shift']) !== '' ? trim((string) $filters['shift']) : null;

        if ($actingUser instanceof User && $actingUser->role === UserRole::Teacher) {
            $teacherId = $actingUser->id;
        }

        $lowThreshold = isset($filters['low_attendance_percent']) && is_numeric($filters['low_attendance_percent'])
            ? max(0.0, min(100.0, (float) $filters['low_attendance_percent']))
            : $followupSettings['low_attendance_percent'];

        $consecutiveThreshold = isset($filters['consecutive_absences']) && is_numeric($filters['consecutive_absences'])
            ? max(1, (int) $filters['consecutive_absences'])
            : $followupSettings['consecutive_absences_threshold'];

        $absentMinClasses = isset($filters['absent_min_classes']) && is_numeric($filters['absent_min_classes'])
            ? max(1, (int) $filters['absent_min_classes'])
            : $followupSettings['absent_followup_threshold'];

        $absentGrouping = ($filters['absent_grouping'] ?? 'week') === 'day' ? 'day' : 'week';

        $offeringsQuery = Offering::query()
            ->with(['batch', 'subject', 'semester', 'teacher', 'programs', 'assessmentScheme', 'attendanceMonthlySubmissions'])
            ->latest('id');

        if ($offeringId !== null) {
            $offeringsQuery->where('id', $offeringId);
        }
        if ($batchId !== null) {
            $offeringsQuery->where('batch_id', $batchId);
        }
        if ($teacherId !== null) {
            $offeringsQuery->where('teacher_id', $teacherId);
        }
        if ($shift !== null) {
            $offeringsQuery->where('shift', $shift);
        }
        if ($programId !== null) {
            $offeringsQuery->where(function ($q) use ($programId): void {
                $q->whereHas('programs', static fn ($pq) => $pq->where('programs.id', $programId))
                    ->orWhereHas('batch.enrollments', static fn ($eq) => $eq->where('enrollments.program_id', $programId));
            });
        }

        $offerings = $offeringsQuery->get();

        $activeCasesByStudent = FollowUpCase::query()
            ->with('assignee:id,name')
            ->where('status', '!=', FollowUpCaseStatus::Resolved->value)
            ->get()
            ->keyBy('student_id');

        $classSheet = null;
        $studentSummary = [];
        $lowAttendance = [];
        $consecutiveAbsences = [];
        $submissionCompliance = [];
        $absentReport = [];

        foreach ($offerings as $offering) {
            $roster = $this->rosterResolver->resolve($offering);
            if ($programId !== null) {
                $roster = $roster->filter(static fn ($enrollment): bool => $enrollment->program_id === $programId)->values();
            }

            $sessionsQuery = ClassSession::query()
                ->where('offering_id', $offering->id)
                ->whereIn('status', [ClassSessionStatus::Held->value, ClassSessionStatus::Makeup->value])
                ->with(['attendanceRecords'])
                ->orderBy('session_date')
                ->orderBy('session_number');

            if ($dateFrom !== null) {
                $sessionsQuery->whereDate('session_date', '>=', $dateFrom);
            }
            if ($dateTo !== null) {
                $sessionsQuery->whereDate('session_date', '<=', $dateTo);
            }

            $sessions = $sessionsQuery->get();
            $heldCredit = (float) $sessions->sum('session_credit');
            $componentMax = $this->calculator->resolveAttendanceComponentMax($offering) ?? 0.0;
            $offeringConfig = $offering->resolvedAttendanceConfig();

            // Build Class Sheet for explicitly selected offering or first matching offering with data
            if ($classSheet === null && ($offeringId !== null || $sessions->isNotEmpty() || $roster->isNotEmpty())) {
                $classSheet = $this->buildClassSheetData(
                    $settings->institute_name,
                    $offering,
                    $roster,
                    $sessions,
                    $heldCredit,
                    $componentMax,
                    $offeringConfig,
                );
            }

            // Student Summary, Low Attendance, Consecutive Absences, and Absent Report per enrollment
            foreach ($roster as $enrollment) {
                $attendedCredit = 0.0;
                $presentCount = 0;
                $absentCount = 0;
                $lateCount = 0;
                $excusedCount = 0;

                $maxStreak = 0;
                $runningStreak = 0;
                $streakDates = [];
                $maxStreakDates = [];
                $periodAbsences = [];

                foreach ($sessions as $session) {
                    $record = $session->attendanceRecords->firstWhere('enrollment_id', $enrollment->id);
                    if ($record === null) {
                        $runningStreak = 0;
                        $streakDates = [];

                        continue;
                    }

                    $attendedCredit += $record->credit;
                    $sessDate = $session->session_date->toDateString();

                    match ($record->status) {
                        AttendanceStatus::Present => $presentCount++,
                        AttendanceStatus::Late => $lateCount++,
                        AttendanceStatus::Excused => $excusedCount++,
                        AttendanceStatus::Absent => $absentCount++,
                    };

                    if ($record->status === AttendanceStatus::Absent) {
                        $runningStreak++;
                        $streakDates[] = $sessDate;
                        if ($runningStreak >= $maxStreak) {
                            $maxStreak = $runningStreak;
                            $maxStreakDates = $streakDates;
                        }

                        if ($absentGrouping === 'day') {
                            $periodKey = $sessDate;
                            $periodLabel = $sessDate;
                        } else {
                            $carbon = Carbon::parse($sessDate);
                            $periodKey = sprintf('%d-W%02d', $carbon->isoWeekYear, $carbon->isoWeek);
                            $periodLabel = sprintf(
                                '%s (%s to %s)',
                                $periodKey,
                                $carbon->startOfWeek()->toDateString(),
                                $carbon->endOfWeek()->toDateString(),
                            );
                        }

                        if (! isset($periodAbsences[$periodKey])) {
                            $periodAbsences[$periodKey] = [
                                'label' => $periodLabel,
                                'count' => 0,
                                'dates' => [],
                            ];
                        }
                        $periodAbsences[$periodKey]['count']++;
                        $periodAbsences[$periodKey]['dates'][] = $sessDate;
                    } else {
                        $runningStreak = 0;
                        $streakDates = [];
                    }
                }

                $calc = $componentMax > 0
                    ? $this->calculator->calculateScore($attendedCredit, $heldCredit, $componentMax, $offeringConfig)
                    : [
                        'percentage' => $heldCredit > 0 ? round(min(100.0, ($attendedCredit / $heldCredit) * 100.0), 2) : 0.0,
                        'score' => 0.0,
                    ];

                $summaryRow = [
                    'enrollment_id' => $enrollment->id,
                    'student_id' => $enrollment->student_id,
                    'student_code' => $enrollment->student->student_code,
                    'student_name' => $enrollment->student->name,
                    'program_code' => $enrollment->program->code,
                    'batch_label' => $enrollment->batch->label,
                    'offering_id' => $offering->id,
                    'subject_name' => $offering->subject->name,
                    'teacher_name' => $offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned',
                    'shift_label' => $offering->shift->label(),
                    'enrollment_status' => $enrollment->status->value,
                    'enrollment_status_label' => $enrollment->status->label(),
                    'held_sessions' => $sessions->count(),
                    'present_sessions' => $presentCount,
                    'absent_sessions' => $absentCount,
                    'late_sessions' => $lateCount,
                    'excused_sessions' => $excusedCount,
                    'attended_credit' => round($attendedCredit, 2),
                    'held_credit' => round($heldCredit, 2),
                    'attendance_percent' => $calc['percentage'],
                    'calculated_mark' => $calc['score'],
                    'component_max' => $componentMax,
                ];
                $studentSummary[] = $summaryRow;

                $isEligibleForAlerts = ! in_array($enrollment->status, [EnrollmentStatus::Do, EnrollmentStatus::Bt], true);

                if ($isEligibleForAlerts && $heldCredit > 0 && $calc['percentage'] < $lowThreshold) {
                    $lowAttendance[] = $summaryRow;
                }

                if ($isEligibleForAlerts && $maxStreak >= $consecutiveThreshold) {
                    $openCase = $activeCasesByStudent->get($enrollment->student_id);
                    $consecutiveAbsences[] = [
                        'enrollment_id' => $enrollment->id,
                        'student_id' => $enrollment->student_id,
                        'student_code' => $enrollment->student->student_code,
                        'student_name' => $enrollment->student->name,
                        'offering_id' => $offering->id,
                        'offering_label' => "{$offering->batch->label} — {$offering->subject->name}",
                        'max_consecutive_absences' => $maxStreak,
                        'current_trailing_absences' => $runningStreak,
                        'last_absent_date' => $maxStreakDates !== [] ? $maxStreakDates[count($maxStreakDates) - 1] : null,
                        'absent_dates' => $maxStreakDates,
                        'open_case_id' => $openCase?->id,
                        'open_case_status' => $openCase?->status->label(),
                    ];
                }

                if ($isEligibleForAlerts) {
                    foreach ($periodAbsences as $periodKey => $bucket) {
                        if ($bucket['count'] >= $absentMinClasses) {
                            $openCase = $activeCasesByStudent->get($enrollment->student_id);
                            $absentReport[] = [
                                'period_key' => (string) $periodKey,
                                'period_label' => $bucket['label'],
                                'offering_id' => $offering->id,
                                'offering_label' => "{$offering->batch->label} — {$offering->subject->name}",
                                'batch_label' => $offering->batch->label,
                                'subject_name' => $offering->subject->name,
                                'teacher_name' => $offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned',
                                'enrollment_id' => $enrollment->id,
                                'student_id' => $enrollment->student_id,
                                'student_code' => $enrollment->student->student_code,
                                'student_name' => $enrollment->student->name,
                                'absent_count' => $bucket['count'],
                                'absent_dates' => $bucket['dates'],
                                'open_case_id' => $openCase?->id,
                                'open_case_status' => $openCase?->status->value,
                                'open_case_assignee' => $openCase?->assignee?->name,
                            ];
                        }
                    }
                }
            }

            // Teacher submission compliance for all months appearing in sessions or existing submissions
            $sessionMonths = $sessions->toBase()->map(static fn (ClassSession $s): string => $s->yearMonthKey());
            $subMonths = $offering->attendanceMonthlySubmissions->pluck('year_month');
            $allMonths = $sessionMonths->merge($subMonths)->unique()->sortDesc()->values();
            $subMap = $offering->attendanceMonthlySubmissions->keyBy('year_month');

            foreach ($allMonths as $ym) {
                $sub = $subMap->get($ym);
                $dueDate = $sub instanceof AttendanceMonthlySubmission
                    ? $sub->due_date
                    : AttendanceMonthlySubmission::computeDueDate($ym, $attSettings['accounts_submission_due_day'], $attSettings['accounts_deadline_mode']);

                $isLocked = $sub instanceof AttendanceMonthlySubmission && $sub->is_locked;
                $isLate = $sub instanceof AttendanceMonthlySubmission && $sub->is_late;
                $isOverdue = ! $isLocked && now()->gt($dueDate->copy()->endOfDay());

                $complianceState = match (true) {
                    $isLocked && $isLate => 'Submitted Late',
                    $isLocked => 'On Time',
                    $isOverdue => 'Overdue',
                    default => 'Pending',
                };

                $submissionCompliance[] = [
                    'offering_id' => $offering->id,
                    'offering_label' => "{$offering->batch->label} — {$offering->subject->name}",
                    'teacher_name' => $offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned',
                    'shift_label' => $offering->shift->label(),
                    'year_month' => $ym,
                    'due_date' => $dueDate->toDateString(),
                    'status' => $sub instanceof AttendanceMonthlySubmission ? $sub->status->value : MonthlySubmissionStatus::Open->value,
                    'is_locked' => $isLocked,
                    'is_late' => $isLate,
                    'days_late' => $sub instanceof AttendanceMonthlySubmission ? $sub->days_late : 0,
                    'is_overdue' => $isOverdue,
                    'compliance_state' => $complianceState,
                    'submitted_at' => $sub?->submitted_at?->toDateTimeString(),
                ];
            }
        }

        usort($lowAttendance, static fn (array $a, array $b): int => $a['attendance_percent'] <=> $b['attendance_percent']);
        usort($consecutiveAbsences, static fn (array $a, array $b): int => $b['max_consecutive_absences'] <=> $a['max_consecutive_absences']);
        usort($absentReport, static fn (array $a, array $b): int => strcmp($b['period_key'], $a['period_key']) ?: ($b['absent_count'] <=> $a['absent_count']));

        return [
            'filters' => [
                'program_id' => $programId,
                'batch_id' => $batchId,
                'offering_id' => $offeringId,
                'teacher_id' => $teacherId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'shift' => $shift,
                'low_attendance_percent' => $lowThreshold,
                'consecutive_absences' => $consecutiveThreshold,
                'absent_min_classes' => $absentMinClasses,
                'absent_grouping' => $absentGrouping,
            ],
            'class_sheet' => $classSheet,
            'student_summary' => $studentSummary,
            'low_attendance' => $lowAttendance,
            'consecutive_absences' => $consecutiveAbsences,
            'submission_compliance' => $submissionCompliance,
            'absent_report' => $absentReport,
        ];
    }

    /**
     * @param  Collection<int, Enrollment>  $roster
     * @param  Collection<int, ClassSession>  $sessions
     * @param  array<string, mixed>  $offeringConfig
     * @return array<string, mixed>
     */
    private function buildClassSheetData(
        string $instituteName,
        Offering $offering,
        Collection $roster,
        Collection $sessions,
        float $heldCredit,
        float $componentMax,
        array $offeringConfig,
    ): array {
        $counters = $this->countersService->forOffering($offering);
        $programCodes = $offering->programs->pluck('code')->implode(', ');
        if ($programCodes === '') {
            $programCodes = $roster->pluck('program.code')->unique()->implode(', ');
        }

        $sessionCols = $sessions->map(static fn (ClassSession $s): array => [
            'id' => $s->id,
            'session_number' => $s->session_number,
            'session_date' => $s->session_date->toDateString(),
            'session_credit' => $s->session_credit,
            'status' => $s->status->value,
        ])->values()->all();

        $rows = [];
        $sl = 1;
        foreach ($roster as $enrollment) {
            $cells = [];
            $attendedCredit = 0.0;

            foreach ($sessions as $session) {
                $rec = $session->attendanceRecords->firstWhere('enrollment_id', $enrollment->id);
                if ($rec !== null) {
                    $attendedCredit += $rec->credit;
                    $cells[$session->id] = [
                        'status' => $rec->status->value,
                        'short' => $rec->status->shortCode(),
                        'credit' => $rec->credit,
                    ];
                } else {
                    $cells[$session->id] = [
                        'status' => 'unmarked',
                        'short' => '—',
                        'credit' => null,
                    ];
                }
            }

            $calc = $componentMax > 0
                ? $this->calculator->calculateScore($attendedCredit, $heldCredit, $componentMax, $offeringConfig)
                : [
                    'percentage' => $heldCredit > 0 ? round(min(100.0, ($attendedCredit / $heldCredit) * 100.0), 2) : 0.0,
                    'score' => 0.0,
                ];

            $rows[] = [
                'sl' => $sl++,
                'enrollment_id' => $enrollment->id,
                'student_code' => $enrollment->student->student_code,
                'student_name' => $enrollment->student->name,
                'class_status' => $enrollment->status->label(),
                'accounts_status' => $enrollment->accounts_status->label(),
                'cells' => $cells,
                'attended_credit' => round($attendedCredit, 2),
                'held_credit' => round($heldCredit, 2),
                'attendance_percent' => $calc['percentage'],
                'calculated_mark' => $calc['score'],
            ];
        }

        return [
            'header' => [
                'institute_name' => $instituteName,
                'offering_id' => $offering->id,
                'teacher_name' => $offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned',
                'courses' => $programCodes,
                'subject_name' => $offering->subject->name,
                'subject_code' => $offering->subject->code,
                'batch_label' => $offering->batch->label,
                'semester_name' => $offering->semester->name,
                'shift' => $offering->shift->label(),
                'schedule' => $offering->schedule ?? 'TBD',
                'course_duration' => $offering->course_duration ?? '—',
                'class_duration' => $offering->class_duration ?? '—',
                'start_date' => $offering->start_date?->toDateString() ?? '—',
                'component_max' => $componentMax,
                'held_credit_total' => round($heldCredit, 2),
                'counters' => $counters,
            ],
            'sessions' => $sessionCols,
            'rows' => $rows,
        ];
    }
}
