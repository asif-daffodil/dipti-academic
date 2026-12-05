<?php

namespace App\Models;

use App\Enums\ActivitySubmissionStatus;
use App\Models\Concerns\Auditable;
use Database\Factories\ActivitySubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $class_activity_id
 * @property int $enrollment_id
 * @property ActivitySubmissionStatus $status
 * @property bool $is_late
 * @property bool $is_ans
 * @property Carbon|null $submitted_at
 * @property float|null $marks_obtained
 * @property string|null $feedback
 * @property int|null $graded_by
 * @property Carbon|null $graded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ClassActivity $activity
 * @property-read Enrollment $enrollment
 */
#[Fillable([
    'class_activity_id',
    'enrollment_id',
    'status',
    'is_late',
    'is_ans',
    'submitted_at',
    'marks_obtained',
    'feedback',
    'graded_by',
    'graded_at',
])]
class ActivitySubmission extends Model
{
    /** @use HasFactory<ActivitySubmissionFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ActivitySubmissionStatus::class,
            'is_late' => 'boolean',
            'is_ans' => 'boolean',
            'submitted_at' => 'datetime',
            'marks_obtained' => 'float',
            'graded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ClassActivity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(ClassActivity::class, 'class_activity_id');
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
    public function gradedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }
}
