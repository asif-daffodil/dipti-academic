<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $offering_id
 * @property string $component_key
 * @property list<string> $activity_types
 * @property bool $include_homework
 * @property string $strategy
 * @property int $applied_rows_count
 * @property int|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Offering $offering
 * @property-read User|null $confirmedBy
 */
#[Fillable([
    'offering_id',
    'component_key',
    'activity_types',
    'include_homework',
    'strategy',
    'applied_rows_count',
    'confirmed_by',
    'confirmed_at',
    'notes',
])]
class ActivityComponentMapping extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activity_types' => 'array',
            'include_homework' => 'boolean',
            'confirmed_at' => 'datetime',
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
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
