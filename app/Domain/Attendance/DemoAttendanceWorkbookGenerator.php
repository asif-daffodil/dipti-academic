<?php

namespace App\Domain\Attendance;

use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Support\Spreadsheets\XlsxWriter;
use Carbon\CarbonImmutable;

final class DemoAttendanceWorkbookGenerator
{
    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly XlsxWriter $xlsxWriter,
    ) {}

    /**
     * Generate a clean anonymized DIPTI-layout attendance XLSX workbook (+ Follow Up sample sheet)
     * aligned with the selected offering roster so dry-run preview & commit work immediately.
     *
     * @return array{filename: string, content: string}
     */
    public function generate(?Offering $offering = null, int $perClassCredit = 1): array
    {
        $credit = $perClassCredit === 2 ? 2 : 1;
        $setting = InstituteSetting::current();

        $offering?->loadMissing(['batch', 'subject', 'semester', 'teacher', 'programs', 'assessmentScheme']);

        $roster = $offering instanceof Offering ? $this->rosterResolver->resolve($offering) : collect();

        $students = [];
        $total = 0;
        $btTo = 0;
        $btFrom = 0;
        $dout = 0;

        if ($roster->isNotEmpty()) {
            foreach ($roster as $enrollment) {
                /** @var Enrollment $enrollment */
                $total++;
                if ($enrollment->transferred_from_enrollment_id !== null) {
                    $btFrom++;
                }
                match ($enrollment->status) {
                    EnrollmentStatus::Bt => $btTo++,
                    EnrollmentStatus::Do => $dout++,
                    default => null,
                };

                $students[] = [
                    'student_code' => $enrollment->student->student_code,
                    'name' => $enrollment->student->name,
                    'study_mode' => $enrollment->study_mode->label(),
                    'accounts_status' => $enrollment->accounts_status->label(),
                    'status' => $enrollment->status,
                ];
            }
        } else {
            for ($i = 1; $i <= 6; $i++) {
                $status = $i === 6 ? EnrollmentStatus::Do : EnrollmentStatus::Active;
                $total++;
                if ($status === EnrollmentStatus::Do) {
                    $dout++;
                }
                $students[] = [
                    'student_code' => sprintf('DSE-260091-%02d', $i),
                    'name' => sprintf('Demo Learner %02d', $i),
                    'study_mode' => $i % 3 === 0 ? 'Online' : 'Physical',
                    'accounts_status' => 'Clear',
                    'status' => $status,
                ];
            }
        }

        $sessionCount = 6;
        $baseDate = CarbonImmutable::today()->subDays(15);
        $sessionDates = [];
        for ($s = 0; $s < $sessionCount; $s++) {
            $sessionDates[] = $baseDate->addDays($s * 2)->toDateString();
        }

        $compMax = 7.0;
        if ($offering instanceof Offering) {
            $scheme = $offering->resolveEffectiveScheme();
            foreach (($scheme?->definition['components'] ?? []) as $comp) {
                if (str_contains(strtolower((string) ($comp['label'] ?? '')), 'attendance')) {
                    $compMax = max(1.0, (float) ($comp['max'] ?? 7));
                    break;
                }
            }
        }

        $teacherName = $offering instanceof Offering && $offering->teacher_id !== null
            ? $offering->teacher->name
            : 'Demo Faculty Instructor';
        $courseLabel = $offering instanceof Offering && $offering->programs->isNotEmpty()
            ? $offering->programs->pluck('code')->implode(' / ')
            : 'DSE';
        $subjectLabel = $offering instanceof Offering
            ? "{$offering->subject->name} ({$offering->subject->code})"
            : 'Web Application Development';
        $batchLabel = $offering instanceof Offering
            ? "{$offering->batch->label} ({$offering->semester->name})"
            : '91st Batch (2nd Semester)';
        $shiftLabel = $offering instanceof Offering ? $offering->shift->label() : 'Afternoon';
        $scheduleLabel = $offering instanceof Offering && $offering->schedule !== null
            ? $offering->schedule
            : 'Sun / Tue 2:30 PM - 5:00 PM';
        $courseDuration = $offering instanceof Offering && $offering->course_duration !== null
            ? $offering->course_duration
            : '6 Months';
        $classDuration = $offering instanceof Offering && $offering->class_duration !== null
            ? $offering->class_duration
            : '2.5 Hours';

        // Build DIPTI-compatible attendance worksheet matching AttendanceWorkbookParser
        $rows = array_fill(0, 11, []);
        $rows[0] = [['value' => $setting->institute_name, 'style' => 1]];
        $rows[1] = [
            '',
            ['value' => "Teacher's Name", 'style' => 2],
            ['value' => $teacherName, 'style' => 3],
            '',
            '',
            '',
            '',
            '',
            ['value' => "Shift: {$shiftLabel}", 'style' => 3],
            '',
            '',
            '',
            '',
            '',
            ['value' => 'Student Status', 'style' => 2],
            ['value' => 'Count', 'style' => 2],
        ];
        $rows[2] = [
            '',
            ['value' => 'Course', 'style' => 2],
            ['value' => $courseLabel, 'style' => 3],
            '',
            '',
            '',
            '',
            '',
            ['value' => 'Course Duration', 'style' => 2],
            ['value' => $courseDuration, 'style' => 3],
            '',
            '',
            '',
            '',
            ['value' => 'Total Stu.', 'style' => 3],
            ['value' => $total, 'style' => 4],
        ];
        $rows[3] = [
            '',
            ['value' => 'Subject', 'style' => 2],
            ['value' => $subjectLabel, 'style' => 3],
            '',
            '',
            '',
            '',
            '',
            ['value' => 'Class Duration', 'style' => 2],
            ['value' => $classDuration, 'style' => 3],
            '',
            '',
            '',
            '',
            ['value' => 'BT To', 'style' => 3],
            ['value' => $btTo, 'style' => 4],
        ];
        $rows[4] = [
            '',
            ['value' => 'Batch', 'style' => 2],
            ['value' => $batchLabel, 'style' => 3],
            '',
            '',
            '',
            '',
            '',
            ['value' => 'Start Date', 'style' => 2],
            ['value' => $sessionDates[0], 'style' => 3],
            '',
            '',
            '',
            '',
            ['value' => 'BT From', 'style' => 3],
            ['value' => $btFrom, 'style' => 4],
        ];
        $rows[5] = [
            '',
            ['value' => 'Schedule', 'style' => 2],
            ['value' => $scheduleLabel, 'style' => 3],
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            ['value' => 'Dout', 'style' => 3],
            ['value' => $dout, 'style' => 4],
        ];
        $rows[7] = [
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            ['value' => 'Regular Class Attendance', 'style' => 5],
            '',
            '',
            '',
            '',
            '',
            ['value' => 'Total Classes', 'style' => 5],
            ['value' => 'Attendance Marks', 'style' => 5],
        ];

        $dateRow = [
            '',
            ['value' => 'SESSION DATES', 'style' => 2],
            '',
            '',
            '',
            '',
            '',
        ];
        $headerRow = [
            ['value' => 'SL', 'style' => 2],
            ['value' => 'ID', 'style' => 2],
            ['value' => 'Student Name', 'style' => 2],
            ['value' => 'Cell no', 'style' => 2],
            ['value' => 'Email', 'style' => 2],
            ['value' => 'Class Status', 'style' => 2],
            ['value' => 'Accounts Status', 'style' => 2],
        ];

        foreach ($sessionDates as $idx => $dateStr) {
            $dateRow[] = ['value' => $dateStr, 'style' => 5];
            $headerRow[] = ['value' => $idx + 1, 'style' => 2];
        }
        $dateRow[] = ['value' => $sessionCount * $credit, 'style' => 5];
        $dateRow[] = ['value' => $compMax, 'style' => 5];
        $headerRow[] = ['value' => 'Total Classes', 'style' => 2];
        $headerRow[] = ['value' => 'Attendance Marks', 'style' => 2];

        $rows[8] = $dateRow;
        $rows[10] = $headerRow;

        $heldTotal = (float) ($sessionCount * $credit);
        foreach ($students as $index => $stu) {
            $sl = $index + 1;
            $isInactive = in_array($stu['status'], [EnrollmentStatus::Do, EnrollmentStatus::Bt], true);

            $row = [
                ['value' => $sl, 'style' => 4],
                ['value' => $stu['student_code'], 'style' => 3],
                ['value' => $stu['name'], 'style' => 3],
                ['value' => sprintf('0170000%04d', $sl), 'style' => 4],
                ['value' => sprintf('demo.learner%02d@example.invalid', $sl), 'style' => 3],
                ['value' => $isInactive ? $stu['status']->label() : $stu['study_mode'], 'style' => 4],
                ['value' => $stu['accounts_status'], 'style' => 4],
            ];

            $attended = 0.0;
            for ($s = 0; $s < $sessionCount; $s++) {
                if ($isInactive) {
                    $cellVal = 0;
                    $style = 6;
                } elseif ($index === 1 && $s >= $sessionCount - 2) {
                    // Demo consecutive absence streak on 2nd active student
                    $cellVal = 0;
                    $style = 6;
                } elseif ($index % 4 === 3 && $s === 1) {
                    $cellVal = 0;
                    $style = 6;
                } else {
                    $cellVal = $credit;
                    $style = 4;
                }
                $attended += (float) $cellVal;
                $row[] = ['value' => $cellVal, 'style' => $style];
            }

            $projMark = round(($attended / $heldTotal) * $compMax, 0);
            $row[] = ['value' => $attended, 'style' => 4];
            $row[] = ['value' => $projMark, 'style' => 4];
            $rows[] = $row;
        }

        $rawSheetTitle = $offering instanceof Offering
            ? "{$offering->subject->code} - {$offering->batch->batch_number}"
            : 'Demo - Attendance';
        $sheetTitle = substr(str_replace(['/', '\\', '?', '*', ':', '[', ']'], '-', $rawSheetTitle), 0, 31);

        // Include a companion Follow Up sheet to demonstrate automatic Follow Up sheet skipping
        $followUpSampleRows = [
            [
                ['value' => 'Follow Up Sheet (Skipped on Attendance Import)', 'style' => 1],
            ],
            [
                ['value' => 'SL', 'style' => 2],
                ['value' => 'Student ID', 'style' => 2],
                ['value' => 'Students Name', 'style' => 2],
                ['value' => 'Contact Number', 'style' => 2],
                ['value' => $sessionDates[max(0, $sessionCount - 1)], 'style' => 2],
            ],
            [
                ['value' => 1, 'style' => 4],
                ['value' => $students[1]['student_code'] ?? $students[0]['student_code'], 'style' => 3],
                ['value' => $students[1]['name'] ?? $students[0]['name'], 'style' => 3],
                ['value' => '01700000002', 'style' => 4],
                ['value' => 'PHR - Demo follow-up note (will attend next class)', 'style' => 3],
            ],
        ];

        $binary = $this->xlsxWriter->toBinary([
            [
                'name' => $sheetTitle,
                'rows' => $rows,
                'merges' => ['A1:P1', 'H8:M8'],
                'landscape' => true,
            ],
            [
                'name' => 'Follow Up Demo',
                'rows' => $followUpSampleRows,
                'merges' => ['A1:E1'],
                'landscape' => true,
            ],
        ]);

        $slug = $offering instanceof Offering
            ? strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', "{$offering->batch->batch_number}-{$offering->subject->code}") ?? 'demo')
            : 'sample';

        return [
            'filename' => "demo-attendance-{$slug}.xlsx",
            'content' => $binary,
        ];
    }
}
