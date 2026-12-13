<?php

namespace App\Domain\Offerings;

use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\OfferingStatus;
use App\Models\AssessmentScheme;
use App\Models\Offering;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;

final class SaveClassAction
{
    public function __construct(
        private readonly EnsureMidSheetAction $ensureMidSheet,
    ) {}

    /**
     * Create or update a class together with its Mid sheet. The mark distribution follows DIPTI's
     * current tabulation sheet, or a single 100-mark column when the subject is a project.
     *
     * @param  array<string, mixed>  $details
     * @param  list<int>|null  $programIds
     */
    public function execute(array $details, ?array $programIds = null, ?Offering $class = null): Offering
    {
        return DB::transaction(function () use ($details, $programIds, $class): Offering {
            if ($class instanceof Offering) {
                $class->update($details);
            } else {
                $class = Offering::query()->create([
                    'assessment_type' => OfferingAssessmentType::Final,
                    'status' => OfferingStatus::Active,
                    'marks_workflow_status' => MarksWorkflowStatus::Draft,
                    ...$this->defaultScheme((int) $details['subject_id']),
                    ...array_filter($details, static fn (mixed $value): bool => $value !== null),
                ]);
            }

            if ($programIds !== null) {
                $class->programs()->sync($programIds);
            }

            $this->ensureMidSheet->execute($class);

            return $class;
        });
    }

    /**
     * @return array{assessment_scheme_id: ?int}
     */
    private function defaultScheme(int $subjectId): array
    {
        $isProject = (bool) Subject::query()->whereKey($subjectId)->value('is_project');

        return [
            'assessment_scheme_id' => AssessmentScheme::query()
                ->active()
                ->where('code', $isProject ? 'legacy-2019-project' : '2026-component')
                ->orderByDesc('version')
                ->value('id'),
        ];
    }
}
