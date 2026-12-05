<?php

namespace App\Models;

use App\Enums\ResultRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $published_result_snapshot_id
 * @property ResultRunStatus $status
 * @property string|null $zip_path
 * @property int $certificate_count
 * @property string|null $error_message
 * @property int|null $requested_by
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PublishedResultSnapshot $publishedResultSnapshot
 * @property-read User|null $requestedBy
 */
#[Fillable([
    'published_result_snapshot_id',
    'status',
    'zip_path',
    'certificate_count',
    'error_message',
    'requested_by',
    'completed_at',
])]
class BulkCertificateExport extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ResultRunStatus::class,
            'certificate_count' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PublishedResultSnapshot, $this>
     */
    public function publishedResultSnapshot(): BelongsTo
    {
        return $this->belongsTo(PublishedResultSnapshot::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
