<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $transcript_number
 * @property int $student_id
 * @property int $published_result_snapshot_id
 * @property int $version
 * @property bool $is_current
 * @property int|null $supersedes_transcript_id
 * @property string|null $reissue_reason
 * @property string $verification_token
 * @property string $file_path
 * @property string $sha256_hash
 * @property int|null $issued_by
 * @property Carbon $issued_at
 * @property array<string, mixed> $payload
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'transcript_number',
    'student_id',
    'published_result_snapshot_id',
    'version',
    'is_current',
    'supersedes_transcript_id',
    'reissue_reason',
    'verification_token',
    'file_path',
    'sha256_hash',
    'issued_by',
    'issued_at',
    'payload',
])]
class Transcript extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'is_current' => 'boolean',
            'issued_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<PublishedResultSnapshot, $this>
     */
    public function publishedResultSnapshot(): BelongsTo
    {
        return $this->belongsTo(PublishedResultSnapshot::class);
    }

    /**
     * @return BelongsTo<Transcript, $this>
     */
    public function supersedesTranscript(): BelongsTo
    {
        return $this->belongsTo(Transcript::class, 'supersedes_transcript_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
