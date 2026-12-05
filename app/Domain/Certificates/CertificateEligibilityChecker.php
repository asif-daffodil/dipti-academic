<?php

namespace App\Domain\Certificates;

use App\Enums\AccountsStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\InstituteSetting;
use App\Models\PublishedResultSnapshot;

final class CertificateEligibilityChecker
{
    /**
     * Evaluate configurable graduation & credential eligibility for an enrollment.
     *
     * @return array{
     *     eligible: bool,
     *     reasons: list<string>,
     *     snapshot: ?PublishedResultSnapshot,
     *     student_entry: ?array<string, mixed>
     * }
     */
    public function check(
        Enrollment $enrollment,
        ?PublishedResultSnapshot $snapshotOverride = null,
    ): array {
        $enrollment->loadMissing(['student', 'program', 'batch']);
        $rules = InstituteSetting::current()->resolvedCertificateEligibility();
        $reasons = [];

        if ($rules['require_program_completed'] && $enrollment->status !== EnrollmentStatus::Completed) {
            $reasons[] = "Program enrollment must be completed (current status: {$enrollment->status->label()}).";
        }

        if ($rules['disallow_payment_hold'] && $enrollment->accounts_status === AccountsStatus::PaymentHold) {
            $reasons[] = 'Student enrollment has an active Payment Hold.';
        }

        if ($rules['disallow_student_hold'] && $enrollment->student->status === StudentStatus::Hold) {
            $reasons[] = 'Student profile is currently On Hold.';
        }

        $snapshot = $snapshotOverride;
        if ($snapshot === null) {
            $snapshot = PublishedResultSnapshot::query()
                ->where('batch_id', $enrollment->batch_id)
                ->where('assessment_type', OfferingAssessmentType::Final->value)
                ->where('is_current', true)
                ->where(function ($q) use ($enrollment): void {
                    $q->where('program_id', $enrollment->program_id)
                        ->orWhereNull('program_id');
                })
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->first();
        }

        $matchedEntry = null;
        if ($snapshot instanceof PublishedResultSnapshot) {
            if (! $snapshot->is_current) {
                $reasons[] = 'Selected published result snapshot is not current.';
            }
            if ($snapshot->assessment_type !== OfferingAssessmentType::Final) {
                $reasons[] = 'Certificates require a Final published result snapshot.';
            }

            foreach (($snapshot->payload['students'] ?? []) as $entry) {
                if ((int) ($entry['enrollment_id'] ?? 0) === $enrollment->id
                    || (int) ($entry['student_id'] ?? 0) === $enrollment->student_id) {
                    $matchedEntry = $entry;
                    break;
                }
            }
        }

        if ($rules['require_final_passed_published']) {
            if (! $snapshot instanceof PublishedResultSnapshot || $matchedEntry === null) {
                $reasons[] = 'No current published Final result record exists for this enrollment.';
            } elseif (! (bool) ($matchedEntry['passed'] ?? false) || ($matchedEntry['status_code'] ?? '') !== 'PASS') {
                $status = (string) ($matchedEntry['status_code'] ?? 'FAIL');
                $reasons[] = "Final published result is not PASS (found: {$status}).";
            }
        }

        return [
            'eligible' => $reasons === [],
            'reasons' => $reasons,
            'snapshot' => $snapshot,
            'student_entry' => $matchedEntry,
        ];
    }
}
