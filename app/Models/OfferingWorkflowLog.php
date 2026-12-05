<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $offering_id
 * @property int|null $acted_by
 * @property string $from_status
 * @property string $to_status
 * @property string $action
 * @property string|null $comment
 * @property Carbon|null $created_at
 * @property-read Offering $offering
 * @property-read User|null $actor
 */
#[Fillable([
    'offering_id',
    'acted_by',
    'from_status',
    'to_status',
    'action',
    'comment',
])]
class OfferingWorkflowLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Offering, $this>
     */
    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}
