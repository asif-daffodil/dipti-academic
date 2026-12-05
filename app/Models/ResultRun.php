<?php

namespace App\Models;

use App\Enums\OfferingAssessmentType;
use App\Enums\ResultRunStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $batch_id
 * @property int $semester_id
 * @property int|null $program_id
 * @property OfferingAssessmentType $assessment_type
 * @property int|null $assessment_scheme_id
 * @property ResultRunStatus $status
 * @property list<array<string, mixed>>|null $missing_offerings
 * @property list<array<string, mixed>>|null $unapproved_offerings
 * @property array<string, mixed>|null $summary_stats
 * @property string|null $error_message
 * @property int|null $generated_by
 * @property Carbon|null $generated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Batch $batch
 * @property-read Semester $semester
 * @property-read Program|null $program
 * @property-read AssessmentScheme|null $assessmentScheme
 * @property-read User|null $generatedBy
 */
#[Fillable([
    'batch_id',
    'semester_id',
    'program_id',
    'assessment_type',
    'assessment_scheme_id',
    'status',
    'missing_offerings',
    'unapproved_offerings',
    'summary_stats',
    'error_message',
    'generated_by',
    'generated_at',
])]
class ResultRun extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assessment_type' => OfferingAssessmentType::class,
            'status' => ResultRunStatus::class,
            'missing_offerings' => 'array',
            'unapproved_offerings' => 'array',
            'summary_stats' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return BelongsTo<Semester, $this>
     */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return BelongsTo<AssessmentScheme, $this>
     */
    public function assessmentScheme(): BelongsTo
    {
        return $this->belongsTo(AssessmentScheme::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    /**
     * @return HasMany<StudentSemesterResult, $this>
     */
    public function studentSemesterResults(): HasMany
    {
        return $this->hasMany(StudentSemesterResult::class);
    }

    /**
     * @return HasMany<PublishedResultSnapshot, $this>
     */
    public function publishedSnapshots(): HasMany
    {
        return $this->hasMany(PublishedResultSnapshot::class);
    }
}
