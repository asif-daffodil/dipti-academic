<?php

namespace App\Models;

use App\Enums\FollowUpOutcomeCode;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $follow_up_case_id
 * @property Carbon|null $logged_at
 * @property FollowUpOutcomeCode|null $outcome_code
 * @property string $remarks
 * @property Carbon|null $next_action_date
 * @property string|null $contacted_phone
 * @property int|null $logged_by
 * @property string $source
 * @property string|null $source_sheet
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read FollowUpCase $followUpCase
 * @property-read User|null $loggedBy
 */
#[Fillable([
    'follow_up_case_id',
    'logged_at',
    'outcome_code',
    'remarks',
    'next_action_date',
    'contacted_phone',
    'logged_by',
    'source',
    'source_sheet',
])]
class FollowUpLog extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'logged_at' => 'date',
            'outcome_code' => FollowUpOutcomeCode::class,
            'next_action_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<FollowUpCase, $this>
     */
    public function followUpCase(): BelongsTo
    {
        return $this->belongsTo(FollowUpCase::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function loggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }
}
