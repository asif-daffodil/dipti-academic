<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Models\Concerns\Auditable;
use Database\Factories\AttendanceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $class_session_id
 * @property int $enrollment_id
 * @property AttendanceStatus $status
 * @property float $credit
 * @property string|null $remarks
 * @property int|null $marked_by
 * @property Carbon|null $marked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ClassSession $classSession
 * @property-read Enrollment $enrollment
 * @property-read User|null $markedBy
 */
#[Fillable([
    'class_session_id',
    'enrollment_id',
    'status',
    'credit',
    'remarks',
    'marked_by',
    'marked_at',
])]
class AttendanceRecord extends Model
{
    /** @use HasFactory<AttendanceRecordFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'credit' => 'float',
            'marked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ClassSession, $this>
     */
    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
