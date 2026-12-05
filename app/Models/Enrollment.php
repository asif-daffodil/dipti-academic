<?php

namespace App\Models;

use App\Enums\AccountsStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudyMode;
use App\Models\Concerns\Auditable;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $batch_id
 * @property int $program_id
 * @property int|null $track_id
 * @property EnrollmentStatus $status
 * @property StudyMode $study_mode
 * @property AccountsStatus $accounts_status
 * @property int|null $transferred_from_enrollment_id
 * @property int|null $transferred_to_enrollment_id
 * @property int|null $transferred_from_batch_id
 * @property int|null $transferred_to_batch_id
 * @property Carbon|null $enrolled_at
 * @property Carbon|null $status_changed_at
 * @property string|null $status_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'student_id',
    'batch_id',
    'program_id',
    'track_id',
    'status',
    'study_mode',
    'accounts_status',
    'transferred_from_enrollment_id',
    'transferred_to_enrollment_id',
    'transferred_from_batch_id',
    'transferred_to_batch_id',
    'enrolled_at',
    'status_changed_at',
    'status_reason',
])]
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use Auditable, HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'study_mode' => StudyMode::class,
            'accounts_status' => AccountsStatus::class,
            'enrolled_at' => 'date',
            'status_changed_at' => 'datetime',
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
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function transferredFromEnrollment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transferred_from_enrollment_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function transferredToEnrollment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transferred_to_enrollment_id');
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function transferredFromBatch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'transferred_from_batch_id');
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function transferredToBatch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'transferred_to_batch_id');
    }

    /**
     * @return BelongsToMany<Offering, $this>
     */
    public function offerings(): BelongsToMany
    {
        return $this->belongsToMany(Offering::class, 'enrollment_offering')
            ->withPivot('status')
            ->withTimestamps();
    }

    /**
     * @return HasMany<AssessmentMark, $this>
     */
    public function marks(): HasMany
    {
        return $this->hasMany(AssessmentMark::class);
    }

    /**
     * @return HasMany<ActivitySubmission, $this>
     */
    public function activitySubmissions(): HasMany
    {
        return $this->hasMany(ActivitySubmission::class);
    }
}
