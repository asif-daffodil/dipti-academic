<?php

namespace App\Models;

use App\Enums\OfferingAssessmentType;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $result_run_id
 * @property int $batch_id
 * @property int $semester_id
 * @property int|null $program_id
 * @property OfferingAssessmentType $assessment_type
 * @property int $version
 * @property bool $is_current
 * @property array<int|string, mixed> $scheme_snapshots
 * @property array<string, mixed> $payload
 * @property string|null $republish_reason
 * @property int|null $supersedes_snapshot_id
 * @property int|null $published_by
 * @property Carbon $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ResultRun $resultRun
 * @property-read Batch $batch
 * @property-read Semester $semester
 * @property-read Program|null $program
 * @property-read PublishedResultSnapshot|null $supersedesSnapshot
 * @property-read User|null $publishedBy
 */
#[Fillable([
    'result_run_id',
    'batch_id',
    'semester_id',
    'program_id',
    'assessment_type',
    'version',
    'is_current',
    'scheme_snapshots',
    'payload',
    'republish_reason',
    'supersedes_snapshot_id',
    'published_by',
    'published_at',
])]
class PublishedResultSnapshot extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assessment_type' => OfferingAssessmentType::class,
            'version' => 'integer',
            'is_current' => 'boolean',
            'scheme_snapshots' => 'array',
            'payload' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ResultRun, $this>
     */
    public function resultRun(): BelongsTo
    {
        return $this->belongsTo(ResultRun::class);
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
     * @return BelongsTo<PublishedResultSnapshot, $this>
     */
    public function supersedesSnapshot(): BelongsTo
    {
        return $this->belongsTo(PublishedResultSnapshot::class, 'supersedes_snapshot_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * @return HasMany<Transcript, $this>
     */
    public function transcripts(): HasMany
    {
        return $this->hasMany(Transcript::class);
    }

    /**
     * @return HasMany<BulkTranscriptExport, $this>
     */
    public function bulkTranscriptExports(): HasMany
    {
        return $this->hasMany(BulkTranscriptExport::class);
    }
}
