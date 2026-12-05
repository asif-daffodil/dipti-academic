<?php

namespace App\Models;

use App\Enums\FollowUpCaseStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int|null $enrollment_id
 * @property int|null $offering_id
 * @property int|null $assigned_to
 * @property FollowUpCaseStatus $status
 * @property string $trigger_type
 * @property int $absent_count
 * @property Carbon|null $last_absent_date
 * @property Carbon|null $next_action_date
 * @property string|null $summary_note
 * @property Carbon $opened_at
 * @property Carbon|null $resolved_at
 * @property string|null $resolution_reason
 * @property bool $auto_closed
 * @property int|null $opened_by
 * @property int|null $resolved_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Student $student
 * @property-read Enrollment|null $enrollment
 * @property-read Offering|null $offering
 * @property-read User|null $assignee
 * @property-read User|null $openedBy
 * @property-read User|null $resolvedBy
 * @property-read Collection<int, FollowUpLog> $logs
 */
#[Fillable([
    'student_id',
    'enrollment_id',
    'offering_id',
    'assigned_to',
    'status',
    'trigger_type',
    'absent_count',
    'last_absent_date',
    'next_action_date',
    'summary_note',
    'opened_at',
    'resolved_at',
    'resolution_reason',
    'auto_closed',
    'opened_by',
    'resolved_by',
])]
class FollowUpCase extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FollowUpCaseStatus::class,
            'absent_count' => 'integer',
            'last_absent_date' => 'date',
            'next_action_date' => 'date',
            'opened_at' => 'datetime',
            'resolved_at' => 'datetime',
            'auto_closed' => 'boolean',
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
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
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
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @return HasMany<FollowUpLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(FollowUpLog::class)->orderByDesc('logged_at')->orderByDesc('id');
    }
}
