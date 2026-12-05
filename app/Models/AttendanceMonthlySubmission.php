<?php

namespace App\Models;

use App\Enums\MonthlySubmissionStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $offering_id
 * @property string $year_month
 * @property Carbon $due_date
 * @property MonthlySubmissionStatus $status
 * @property bool $is_locked
 * @property bool $is_late
 * @property int $days_late
 * @property int|null $submitted_by
 * @property Carbon|null $submitted_at
 * @property string|null $notes
 * @property int|null $unlocked_by
 * @property Carbon|null $unlocked_at
 * @property string|null $unlock_reason
 * @property array<string, mixed>|null $summary_payload
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Offering $offering
 * @property-read User|null $submittedBy
 * @property-read User|null $unlockedBy
 */
#[Fillable([
    'offering_id',
    'year_month',
    'due_date',
    'status',
    'is_locked',
    'is_late',
    'days_late',
    'submitted_by',
    'submitted_at',
    'notes',
    'unlocked_by',
    'unlocked_at',
    'unlock_reason',
    'summary_payload',
])]
class AttendanceMonthlySubmission extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'status' => MonthlySubmissionStatus::class,
            'is_locked' => 'boolean',
            'is_late' => 'boolean',
            'days_late' => 'integer',
            'submitted_at' => 'datetime',
            'unlocked_at' => 'datetime',
            'summary_payload' => 'array',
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
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function unlockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unlocked_by');
    }

    public static function isMonthLocked(int $offeringId, string $yearMonth): bool
    {
        return self::query()
            ->where('offering_id', $offeringId)
            ->where('year_month', $yearMonth)
            ->where('is_locked', true)
            ->exists();
    }

    public static function computeDueDate(string $yearMonth, int $dueDay = 10, string $mode = 'following_month'): Carbon
    {
        $monthStart = Carbon::createFromFormat('Y-m-d', "{$yearMonth}-01")->startOfDay();
        $targetMonth = $mode === 'current_month' ? $monthStart : $monthStart->copy()->addMonth();
        $clampedDay = min(max(1, $dueDay), $targetMonth->daysInMonth);

        return $targetMonth->day($clampedDay)->startOfDay();
    }
}
