<?php

namespace App\Domain\Activities;

use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\ActivitySubmissionStatus;
use App\Enums\ActivityType;
use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Models\ActivitySubmission;
use App\Models\AttendanceRecord;
use App\Models\ClassActivity;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Support\Collection;

final class ClassActivityReportService
{
    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
    ) {}

    /**
     * Build class activity analytics (completion rate, average marks, late/missing list, combined participation).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters, ?User $actingUser = null): array
    {
        $settings = InstituteSetting::current();
        $attSettings = $settings->resolvedAttendanceSettings();
        $followupSettings = $settings->resolvedFollowupSettings();
        $activitySettings = $settings->resolvedActivitySettings();

        $programId = isset($filters['program_id']) && $filters['program_id'] !== '' ? (int) $filters['program_id'] : null;
        $batchId = isset($filters['batch_id']) && $filters['batch_id'] !== '' ? (int) $filters['batch_id'] : null;
        $offeringId = isset($filters['offering_id']) && $filters['offering_id'] !== '' ? (int) $filters['offering_id'] : null;
        $activityType = isset($filters['activity_type']) && trim((string) $filters['activity_type']) !== '' ? trim((string) $filters['activity_type']) : null;
        $dateFrom = isset($filters['date_from']) && trim((string) $filters['date_from']) !== '' ? trim((string) $filters['date_from']) : null;
        $dateTo = isset($filters['date_to']) && trim((string) $filters['date_to']) !== '' ? trim((string) $filters['date_to']) : null;

        $offeringsQuery = Offering::query()
            ->main()
            ->with(['batch:id,label,batch_number', 'subject:id,code,name', 'semester:id,name', 'teacher:id,name', 'programs:id,code'])
            ->latest('id');

        if ($actingUser instanceof User && $actingUser->role === UserRole::Teacher) {
            $offeringsQuery->forTeacher($actingUser);
        }
        if ($offeringId !== null) {
            $offeringsQuery->where('id', $offeringId);
        }
        if ($batchId !== null) {
            $offeringsQuery->where('batch_id', $batchId);
        }
        if ($programId !== null) {
            $offeringsQuery->whereHas('programs', static fn ($q) => $q->where('programs.id', $programId));
        }

        $offerings = $offeringsQuery->get();
        $offeringIds = $offerings->pluck('id')->all();

        if ($offeringIds === []) {
            return $this->emptyReport($filters, $followupSettings, $activitySettings);
        }

        $activities = ClassActivity::query()
            ->whereIn('offering_id', $offeringIds)
            ->when($activityType !== null, static fn ($q) => $q->where('type', $activityType))
            ->when($dateFrom !== null, static fn ($q) => $q->whereDate('due_at', '>=', $dateFrom))
            ->when($dateTo !== null, static fn ($q) => $q->whereDate('due_at', '<=', $dateTo))
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();

        $activityIds = $activities->pluck('id')->all();

        $submissionsByActivity = $activityIds !== []
            ? ActivitySubmission::query()
                ->whereIn('class_activity_id', $activityIds)
                ->get()
                ->groupBy('class_activity_id')
            : collect();

        $sessions = ClassSession::query()
            ->whereIn('offering_id', $offeringIds)
            ->whereIn('status', [ClassSessionStatus::Held->value, ClassSessionStatus::Makeup->value])
            ->get(['id', 'offering_id', 'session_credit']);

        $sessionIds = $sessions->pluck('id')->all();
        $heldCreditByOffering = [];
        foreach ($sessions as $session) {
            $heldCreditByOffering[$session->offering_id] = ($heldCreditByOffering[$session->offering_id] ?? 0.0) + (float) $session->session_credit;
        }

        $attendanceBySessionAndEnrollment = $sessionIds !== []
            ? AttendanceRecord::query()
                ->whereIn('class_session_id', $sessionIds)
                ->get(['class_session_id', 'enrollment_id', 'status', 'credit'])
                ->groupBy('enrollment_id')
            : collect();

        $sessionOfferingLookup = [];
        foreach ($sessions as $sess) {
            $sessionOfferingLookup[$sess->id] = $sess->offering_id;
        }

        // Preload rosters per offering cleanly
        /** @var array<int, Collection<int, Enrollment>> $rostersByOffering */
        $rostersByOffering = [];
        foreach ($offerings as $offering) {
            $roster = $this->rosterResolver->resolve($offering);
            if ($programId !== null) {
                $roster = $roster->filter(static fn (Enrollment $e): bool => $e->program_id === $programId)->values();
            }
            $rostersByOffering[$offering->id] = $roster;
        }

        $activitiesByOffering = $activities->groupBy('offering_id');

        $activityBreakdown = [];
        $studentRows = [];
        $lateMissingEntries = [];

        $totalExpectedCount = 0;
        $totalCompletedCount = 0;
        $totalLateCount = 0;
        $totalMissingAnsCount = 0;
        $marksPercentSum = 0.0;
        $marksPercentSamples = 0;
        $participationSum = 0.0;
        $participationSamples = 0;

        $attWeight = $activitySettings['participation_attendance_weight'];
        $actWeight = $activitySettings['participation_activity_weight'];
        $weightDenom = ($attWeight + $actWeight) > 0.0 ? ($attWeight + $actWeight) : 1.0;

        foreach ($offerings as $offering) {
            $offeringLabel = "{$offering->batch->label} — {$offering->subject->name}";
            $offeringActivities = $activitiesByOffering->get($offering->id, collect());
            if ($offeringActivities->isEmpty()) {
                continue;
            }

            $roster = $rostersByOffering[$offering->id] ?? collect();
            $activeRoster = $roster->filter(
                static fn (Enrollment $e): bool => ! in_array($e->status, [EnrollmentStatus::Do, EnrollmentStatus::Bt], true),
            )->values();

            $activeTargetCount = $activeRoster->count();

            foreach ($offeringActivities as $activity) {
                /** @var ClassActivity $activity */
                $subs = $submissionsByActivity->get($activity->id, collect())->keyBy('enrollment_id');
                $completed = 0;
                $graded = 0;
                $late = 0;
                $missing = 0;
                $ans = 0;
                $marksSum = 0.0;

                foreach ($activeRoster as $enrollment) {
                    $sub = $subs->get($enrollment->id);
                    if ($sub instanceof ActivitySubmission) {
                        if ($sub->is_late) {
                            $late++;
                        }
                        if ($sub->status === ActivitySubmissionStatus::Missing || $sub->is_ans) {
                            $missing++;
                            if ($sub->is_ans) {
                                $ans++;
                            }
                            $lateMissingEntries[] = [
                                'student_code' => $enrollment->student->student_code,
                                'student_name' => $enrollment->student->name,
                                'batch_label' => $offering->batch->label,
                                'offering_label' => $offeringLabel,
                                'activity_id' => $activity->id,
                                'activity_title' => $activity->title,
                                'activity_type_label' => $activity->type->label(),
                                'due_at' => $activity->due_at?->toDateTimeString(),
                                'status_label' => $sub->is_ans ? 'Missing (ANS)' : 'Missing',
                                'is_late' => false,
                                'is_ans' => $sub->is_ans,
                                'submitted_at' => null,
                            ];
                        } else {
                            $completed++;
                            if ($sub->status === ActivitySubmissionStatus::Graded && $sub->marks_obtained !== null) {
                                $graded++;
                                $marksSum += (float) $sub->marks_obtained;
                            }
                            if ($sub->is_late) {
                                $lateMissingEntries[] = [
                                    'student_code' => $enrollment->student->student_code,
                                    'student_name' => $enrollment->student->name,
                                    'batch_label' => $offering->batch->label,
                                    'offering_label' => $offeringLabel,
                                    'activity_id' => $activity->id,
                                    'activity_title' => $activity->title,
                                    'activity_type_label' => $activity->type->label(),
                                    'due_at' => $activity->due_at?->toDateTimeString(),
                                    'status_label' => $sub->status === ActivitySubmissionStatus::Graded ? 'Late (Graded)' : 'Late',
                                    'is_late' => true,
                                    'is_ans' => false,
                                    'submitted_at' => $sub->submitted_at?->toDateTimeString(),
                                ];
                            }
                        }
                    } else {
                        // Past due date with no submission counts toward unsubmitted missing
                        if ($activity->due_at !== null && $activity->due_at->isPast()) {
                            $missing++;
                            $lateMissingEntries[] = [
                                'student_code' => $enrollment->student->student_code,
                                'student_name' => $enrollment->student->name,
                                'batch_label' => $offering->batch->label,
                                'offering_label' => $offeringLabel,
                                'activity_id' => $activity->id,
                                'activity_title' => $activity->title,
                                'activity_type_label' => $activity->type->label(),
                                'due_at' => $activity->due_at->toDateTimeString(),
                                'status_label' => 'Not Submitted',
                                'is_late' => false,
                                'is_ans' => false,
                                'submitted_at' => null,
                            ];
                        }
                    }
                }

                $avgMarks = $graded > 0 ? round($marksSum / $graded, 2) : 0.0;
                $avgPercent = ($graded > 0 && $activity->max_marks > 0)
                    ? round(($avgMarks / $activity->max_marks) * 100.0, 2)
                    : 0.0;
                $completionRate = $activeTargetCount > 0 ? round(($completed / $activeTargetCount) * 100.0, 2) : 0.0;

                $activityBreakdown[] = [
                    'id' => $activity->id,
                    'offering_id' => $offering->id,
                    'offering_label' => $offeringLabel,
                    'type' => $activity->type->value,
                    'type_label' => $activity->type->label(),
                    'title' => $activity->title,
                    'due_at' => $activity->due_at?->toDateTimeString(),
                    'max_marks' => $activity->max_marks,
                    'target_count' => $activeTargetCount,
                    'completed_count' => $completed,
                    'graded_count' => $graded,
                    'late_count' => $late,
                    'missing_count' => $missing,
                    'ans_count' => $ans,
                    'completion_rate' => $completionRate,
                    'average_marks' => $avgMarks,
                    'average_percent' => $avgPercent,
                ];

                $totalExpectedCount += $activeTargetCount;
                $totalCompletedCount += $completed;
                $totalLateCount += $late;
                $totalMissingAnsCount += $missing;
                if ($graded > 0) {
                    $marksPercentSum += $avgPercent;
                    $marksPercentSamples++;
                }
            }

            // Build student-wise participation & late/missing summary per offering
            $heldCredit = $heldCreditByOffering[$offering->id] ?? 0.0;
            $lateFactor = $attSettings['late_credit_factor'];
            $excusedFactor = $attSettings['excused_credit_factor'];

            foreach ($activeRoster as $enrollment) {
                $activitiesTotal = $offeringActivities->count();
                $stuCompleted = 0;
                $stuLate = 0;
                $stuMissing = 0;
                $stuAns = 0;
                $stuEarned = 0.0;
                $stuPossible = 0.0;
                $lateNames = [];
                $missingNames = [];

                foreach ($offeringActivities as $activity) {
                    $sub = $submissionsByActivity->get($activity->id, collect())->firstWhere('enrollment_id', $enrollment->id);
                    $stuPossible += $activity->max_marks;

                    if ($sub instanceof ActivitySubmission) {
                        if ($sub->is_late) {
                            $stuLate++;
                            $lateNames[] = $activity->title;
                        }
                        if ($sub->status === ActivitySubmissionStatus::Missing || $sub->is_ans) {
                            $stuMissing++;
                            if ($sub->is_ans) {
                                $stuAns++;
                            }
                            $missingNames[] = $activity->title.($sub->is_ans ? ' (ANS)' : '');
                        } else {
                            $stuCompleted++;
                            if ($sub->status === ActivitySubmissionStatus::Graded && $sub->marks_obtained !== null) {
                                $stuEarned += (float) $sub->marks_obtained;
                            }
                        }
                    } elseif ($activity->due_at !== null && $activity->due_at->isPast()) {
                        $stuMissing++;
                        $missingNames[] = $activity->title;
                    }
                }

                $attendedCredit = 0.0;
                /** @var Collection<int, AttendanceRecord> $attRecords */
                $attRecords = $attendanceBySessionAndEnrollment->get($enrollment->id, collect());
                foreach ($attRecords as $rec) {
                    /** @var AttendanceRecord $rec */
                    if (($sessionOfferingLookup[$rec->class_session_id] ?? null) !== $offering->id) {
                        continue;
                    }
                    $attendedCredit += match ($rec->status) {
                        AttendanceStatus::Present => (float) $rec->credit,
                        AttendanceStatus::Late => (float) $rec->credit * $lateFactor,
                        AttendanceStatus::Excused => (float) $rec->credit * $excusedFactor,
                        AttendanceStatus::Absent => 0.0,
                    };
                }

                $attendancePercent = $heldCredit > 0.0
                    ? round(min(100.0, ($attendedCredit / $heldCredit) * 100.0), 2)
                    : 0.0;
                $completionRate = $activitiesTotal > 0 ? round(($stuCompleted / $activitiesTotal) * 100.0, 2) : 0.0;
                $avgActivityPercent = $stuPossible > 0.0 ? round(($stuEarned / $stuPossible) * 100.0, 2) : 0.0;

                $participationScore = $heldCredit > 0.0
                    ? round((($attendancePercent * $attWeight) + ($completionRate * $actWeight)) / $weightDenom, 2)
                    : $completionRate;

                $lowAtt = $heldCredit > 0.0 && $attendancePercent < $followupSettings['low_attendance_percent'];
                $missingWork = $stuMissing >= $activitySettings['risk_min_missing_activities'];
                $isAtRisk = $activitySettings['risk_logic_mode'] === 'or'
                    ? ($lowAtt || $missingWork)
                    : ($lowAtt && $missingWork);

                $studentRows[] = [
                    'enrollment_id' => $enrollment->id,
                    'student_code' => $enrollment->student->student_code,
                    'student_name' => $enrollment->student->name,
                    'program_code' => $enrollment->program->code,
                    'batch_label' => $offering->batch->label,
                    'offering_id' => $offering->id,
                    'offering_label' => $offeringLabel,
                    'activities_total' => $activitiesTotal,
                    'completed_count' => $stuCompleted,
                    'late_count' => $stuLate,
                    'missing_count' => $stuMissing,
                    'ans_count' => $stuAns,
                    'completion_rate' => $completionRate,
                    'marks_earned' => round($stuEarned, 2),
                    'marks_possible' => round($stuPossible, 2),
                    'activity_average_percent' => $avgActivityPercent,
                    'attendance_percent' => $attendancePercent,
                    'has_attendance' => $heldCredit > 0.0,
                    'participation_score' => $participationScore,
                    'late_activities' => $lateNames,
                    'missing_activities' => $missingNames,
                    'is_at_risk' => $isAtRisk,
                ];

                $participationSum += $participationScore;
                $participationSamples++;
            }
        }

        usort($studentRows, static fn (array $a, array $b): int => [$b['missing_count'], $b['late_count'], $a['participation_score']] <=> [$a['missing_count'], $a['late_count'], $b['participation_score']]);

        $overallCompletionRate = $totalExpectedCount > 0 ? round(($totalCompletedCount / $totalExpectedCount) * 100.0, 2) : 0.0;
        $avgMarksPercent = $marksPercentSamples > 0 ? round($marksPercentSum / $marksPercentSamples, 2) : 0.0;
        $avgParticipation = $participationSamples > 0 ? round($participationSum / $participationSamples, 2) : 0.0;

        $uniqueStudentsCount = collect($studentRows)->pluck('student_code')->unique()->count();

        return [
            'filters' => [
                'program_id' => $programId !== null ? (string) $programId : '',
                'batch_id' => $batchId !== null ? (string) $batchId : '',
                'offering_id' => $offeringId !== null ? (string) $offeringId : '',
                'activity_type' => $activityType ?? '',
                'date_from' => $dateFrom ?? '',
                'date_to' => $dateTo ?? '',
            ],
            'summary' => [
                'offerings_count' => count(array_unique(array_column($activityBreakdown, 'offering_id'))),
                'activities_count' => count($activityBreakdown),
                'students_count' => $uniqueStudentsCount,
                'overall_completion_rate' => $overallCompletionRate,
                'average_marks_percent' => $avgMarksPercent,
                'late_count' => $totalLateCount,
                'missing_ans_count' => $totalMissingAnsCount,
                'average_participation_score' => $avgParticipation,
                'risk_flagged_count' => count(array_filter($studentRows, static fn (array $r): bool => $r['is_at_risk'])),
            ],
            'thresholds' => [
                'low_attendance_percent' => $followupSettings['low_attendance_percent'],
                'risk_min_missing_activities' => $activitySettings['risk_min_missing_activities'],
                'risk_logic_mode' => $activitySettings['risk_logic_mode'],
            ],
            'activity_breakdown' => $activityBreakdown,
            'student_rows' => $studentRows,
            'late_missing_entries' => $lateMissingEntries,
            'activity_type_options' => array_map(static fn (ActivityType $t): array => [
                'value' => $t->value,
                'label' => $t->label(),
            ], ActivityType::cases()),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $followupSettings
     * @param  array<string, mixed>  $activitySettings
     * @return array<string, mixed>
     */
    private function emptyReport(array $filters, array $followupSettings, array $activitySettings): array
    {
        return [
            'filters' => [
                'program_id' => (string) ($filters['program_id'] ?? ''),
                'batch_id' => (string) ($filters['batch_id'] ?? ''),
                'offering_id' => (string) ($filters['offering_id'] ?? ''),
                'activity_type' => (string) ($filters['activity_type'] ?? ''),
                'date_from' => (string) ($filters['date_from'] ?? ''),
                'date_to' => (string) ($filters['date_to'] ?? ''),
            ],
            'summary' => [
                'offerings_count' => 0,
                'activities_count' => 0,
                'students_count' => 0,
                'overall_completion_rate' => 0.0,
                'average_marks_percent' => 0.0,
                'late_count' => 0,
                'missing_ans_count' => 0,
                'average_participation_score' => 0.0,
                'risk_flagged_count' => 0,
            ],
            'thresholds' => [
                'low_attendance_percent' => $followupSettings['low_attendance_percent'],
                'risk_min_missing_activities' => $activitySettings['risk_min_missing_activities'],
                'risk_logic_mode' => $activitySettings['risk_logic_mode'],
            ],
            'activity_breakdown' => [],
            'student_rows' => [],
            'late_missing_entries' => [],
            'activity_type_options' => array_map(static fn (ActivityType $t): array => [
                'value' => $t->value,
                'label' => $t->label(),
            ], ActivityType::cases()),
        ];
    }
}
