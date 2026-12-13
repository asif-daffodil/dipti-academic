<?php

namespace Database\Seeders;

use App\Domain\Offerings\EnsureMidSheetAction;
use App\Enums\AccountsStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\OfferingShift;
use App\Enums\OfferingStatus;
use App\Enums\StudentStatus;
use App\Enums\StudyMode;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Seeder;

class StudentRosterSeeder extends Seeder
{
    /**
     * Seed 100% synthetic/anonymized students, enrollments, transfers, and course offerings.
     */
    public function run(): void
    {
        $batch88 = Batch::query()->where('batch_number', 88)->firstOrFail();
        $batch91 = Batch::query()->where('batch_number', 91)->firstOrFail();

        $dse = Program::query()->where('code', 'DSE')->firstOrFail();
        $dwec = Program::query()->where('code', 'DWEC')->firstOrFail();
        $trackJ = Track::query()->where('program_id', $dse->id)->where('code', 'J')->first();

        $sem1 = Semester::query()->where('code', 'SEM-1')->firstOrFail();
        $sem2 = Semester::query()->where('code', 'SEM-2')->firstOrFail();

        $nodeJs = Subject::query()->where('code', 'NODE201')->firstOrFail();
        $react = Subject::query()->where('code', 'REACT101')->firstOrFail();
        $js = Subject::query()->where('code', 'JS101')->firstOrFail();

        $scheme2026 = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

        $teacher1 = User::query()->where('email', 'teacher@dipti.com.bd')->firstOrFail();
        $teacher2 = User::query()->where('email', 'teacher2@dipti.com.bd')->firstOrFail();

        $offeringNode = Offering::query()->firstOrCreate(
            [
                'batch_id' => $batch88->id,
                'subject_id' => $nodeJs->id,
                'semester_id' => $sem2->id,
                'assessment_type' => OfferingAssessmentType::Final,
            ],
            [
                'teacher_id' => $teacher1->id,
                'track_id' => $trackJ?->id,
                'assessment_scheme_id' => $scheme2026->id,
                'shift' => OfferingShift::Afternoon,
                'schedule' => 'Sun / Tue 2:30 PM - 5:00 PM',
                'room' => 'Lab-201',
                'start_date' => '2025-10-01',
                'end_date' => '2026-01-13',
                'course_duration' => '6 Months',
                'class_duration' => '2.5 Hours',
                'status' => OfferingStatus::Active,
                'marks_workflow_status' => MarksWorkflowStatus::Draft,
            ],
        );
        $offeringNode->programs()->syncWithoutDetaching([$dse->id, $dwec->id]);

        $offeringReact = Offering::query()->firstOrCreate(
            [
                'batch_id' => $batch91->id,
                'subject_id' => $react->id,
                'semester_id' => $sem1->id,
                'assessment_type' => OfferingAssessmentType::Final,
            ],
            [
                'teacher_id' => $teacher2->id,
                'track_id' => null,
                'assessment_scheme_id' => $scheme2026->id,
                'shift' => OfferingShift::Morning,
                'schedule' => 'Mon / Wed 10:00 AM - 12:30 PM',
                'room' => 'Lab-104',
                'start_date' => '2026-01-15',
                'end_date' => '2026-03-15',
                'course_duration' => '6 Months',
                'class_duration' => '2.5 Hours',
                'status' => OfferingStatus::Active,
                'marks_workflow_status' => MarksWorkflowStatus::Draft,
            ],
        );
        $offeringReact->programs()->syncWithoutDetaching([$dwec->id]);

        $offeringJs = Offering::query()->firstOrCreate(
            [
                'batch_id' => $batch88->id,
                'subject_id' => $js->id,
                'semester_id' => $sem2->id,
                'assessment_type' => OfferingAssessmentType::Final,
            ],
            [
                'teacher_id' => $teacher2->id,
                'track_id' => $trackJ?->id,
                'assessment_scheme_id' => $scheme2026->id,
                'shift' => OfferingShift::Evening,
                'schedule' => 'Thu / Sat 6:00 PM - 8:30 PM',
                'room' => 'Lab-205',
                'start_date' => '2025-10-01',
                'end_date' => '2026-01-13',
                'course_duration' => '6 Months',
                'class_duration' => '2.5 Hours',
                'status' => OfferingStatus::Active,
                'marks_workflow_status' => MarksWorkflowStatus::Draft,
            ],
        );
        $offeringJs->programs()->syncWithoutDetaching([$dse->id]);

        for ($i = 1; $i <= 8; $i++) {
            $code = sprintf('DSE-250088-%02d', $i);
            $studentStatus = $i === 8 ? StudentStatus::Do : StudentStatus::Active;
            $enrollmentStatus = $i === 8 ? EnrollmentStatus::Do : EnrollmentStatus::Active;

            $student = Student::query()->updateOrCreate(
                ['student_code' => $code],
                [
                    'name' => sprintf('Synthetic Learner B88-%02d', $i),
                    'phone' => sprintf('017000088%02d', $i),
                    'email' => sprintf('learner.b88.%02d@example.invalid', $i),
                    'status' => $studentStatus,
                ],
            );

            $enrollment = Enrollment::query()->updateOrCreate(
                [
                    'student_id' => $student->id,
                    'batch_id' => $batch88->id,
                    'program_id' => $dse->id,
                ],
                [
                    'track_id' => $trackJ?->id,
                    'status' => $enrollmentStatus,
                    'study_mode' => $i % 3 === 0 ? StudyMode::Online : StudyMode::Physical,
                    'accounts_status' => $i === 7 ? AccountsStatus::DuesFollowUp : AccountsStatus::Clear,
                    'enrolled_at' => '2025-07-01',
                    'status_reason' => $i === 8 ? 'Seeded synthetic drop-out example' : null,
                ],
            );

            $offeringNode->enrollments()->syncWithoutDetaching([$enrollment->id => ['status' => 'enrolled']]);
            $offeringJs->enrollments()->syncWithoutDetaching([$enrollment->id => ['status' => 'enrolled']]);
        }

        // Seed a batch transfer student from Batch 88 -> Batch 91
        $btStudent = Student::query()->updateOrCreate(
            ['student_code' => 'DWEC-250088-09'],
            [
                'name' => 'Synthetic Transfer Learner 09',
                'phone' => '01700008809',
                'email' => 'learner.bt.09@example.invalid',
                'status' => StudentStatus::Active,
            ],
        );

        $targetEnrollment = Enrollment::query()->updateOrCreate(
            [
                'student_id' => $btStudent->id,
                'batch_id' => $batch91->id,
                'program_id' => $dwec->id,
            ],
            [
                'status' => EnrollmentStatus::Active,
                'study_mode' => StudyMode::Physical,
                'accounts_status' => AccountsStatus::Clear,
                'transferred_from_batch_id' => $batch88->id,
                'enrolled_at' => '2026-01-10',
                'status_reason' => 'Transferred into Batch 91',
            ],
        );

        $sourceEnrollment = Enrollment::query()->updateOrCreate(
            [
                'student_id' => $btStudent->id,
                'batch_id' => $batch88->id,
                'program_id' => $dwec->id,
            ],
            [
                'status' => EnrollmentStatus::Bt,
                'study_mode' => StudyMode::Physical,
                'accounts_status' => AccountsStatus::Clear,
                'transferred_to_batch_id' => $batch91->id,
                'transferred_to_enrollment_id' => $targetEnrollment->id,
                'enrolled_at' => '2025-07-01',
                'status_changed_at' => now(),
                'status_reason' => 'Seeded synthetic batch transfer to Batch 91',
            ],
        );

        $targetEnrollment->update([
            'transferred_from_enrollment_id' => $sourceEnrollment->id,
        ]);

        $offeringNode->enrollments()->syncWithoutDetaching([$sourceEnrollment->id => ['status' => 'enrolled']]);
        $offeringReact->enrollments()->syncWithoutDetaching([$targetEnrollment->id => ['status' => 'enrolled']]);

        for ($j = 1; $j <= 5; $j++) {
            $code = sprintf('DWEC-260091-%02d', $j);
            $student = Student::query()->updateOrCreate(
                ['student_code' => $code],
                [
                    'name' => sprintf('Synthetic Learner B91-%02d', $j),
                    'phone' => sprintf('017000091%02d', $j),
                    'email' => sprintf('learner.b91.%02d@example.invalid', $j),
                    'status' => StudentStatus::Active,
                ],
            );

            $enrollment = Enrollment::query()->updateOrCreate(
                [
                    'student_id' => $student->id,
                    'batch_id' => $batch91->id,
                    'program_id' => $dwec->id,
                ],
                [
                    'status' => EnrollmentStatus::Active,
                    'study_mode' => StudyMode::Physical,
                    'accounts_status' => AccountsStatus::Clear,
                    'enrolled_at' => '2026-01-10',
                ],
            );

            $offeringReact->enrollments()->syncWithoutDetaching([$enrollment->id => ['status' => 'enrolled']]);
        }

        $ensureMidSheet = app(EnsureMidSheetAction::class);
        foreach ([$offeringNode, $offeringReact, $offeringJs] as $class) {
            $ensureMidSheet->execute($class);
        }
    }
}
