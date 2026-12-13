<?php

namespace App\Models;

use App\Enums\ClassSessionStatus;
use App\Enums\UserRole;
use App\Models\Concerns\Auditable;
use Carbon\CarbonInterface;
use Database\Factories\ClassSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $offering_id
 * @property Carbon $session_date
 * @property int $session_number
 * @property int $duration_minutes
 * @property string|null $topic
 * @property ClassSessionStatus $status
 * @property float $session_credit
 * @property Carbon|null $marked_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Offering $offering
 * @property-read Collection<int, AttendanceRecord> $attendanceRecords
 * @property-read User|null $createdBy
 * @property-read User|null $updatedBy
 */
#[Fillable([
    'offering_id',
    'session_date',
    'session_number',
    'duration_minutes',
    'topic',
    'status',
    'session_credit',
    'marked_at',
    'created_by',
    'updated_by',
])]
class ClassSession extends Model
{
    /** @use HasFactory<ClassSessionFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'session_number' => 'integer',
            'duration_minutes' => 'integer',
            'status' => ClassSessionStatus::class,
            'session_credit' => 'float',
            'marked_at' => 'datetime',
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
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function yearMonthKey(): string
    {
        return $this->session_date->format('Y-m');
    }

    public function isOutsideEditWindow(?int $windowHours = null, ?CarbonInterface $referenceNow = null): bool
    {
        $hours = $windowHours ?? InstituteSetting::current()->resolvedAttendanceSettings()['edit_window_hours'];
        if ($hours <= 0) {
            return true;
        }

        $anchor = $this->marked_at ?? $this->created_at;
        if (! $anchor instanceof CarbonInterface) {
            return false;
        }

        $now = $referenceNow ?? now();

        return $anchor->diffInSeconds($now, false) > ($hours * 3600);
    }

    /**
     * Teachers lose edit access once the window closes; coordinators and the Academic Section keep it.
     *
     * @param  array{edit_window_hours: int, lock_teacher_after_edit_window: bool}  $settings
     */
    public function isEditLockedFor(?User $user, array $settings): bool
    {
        return $user?->role === UserRole::Teacher
            && $settings['lock_teacher_after_edit_window']
            && $this->isOutsideEditWindow($settings['edit_window_hours']);
    }
}
