<?php

namespace App\Models;

use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\OfferingShift;
use App\Enums\OfferingStatus;
use App\Enums\UserRole;
use App\Models\Concerns\Auditable;
use Database\Factories\OfferingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $main_offering_id
 * @property int $batch_id
 * @property int $subject_id
 * @property int $semester_id
 * @property int|null $teacher_id
 * @property int|null $track_id
 * @property int|null $assessment_scheme_id
 * @property string|null $scheme_variant
 * @property OfferingAssessmentType $assessment_type
 * @property OfferingShift $shift
 * @property string|null $schedule
 * @property string|null $room
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property string|null $course_duration
 * @property string|null $class_duration
 * @property array<string, mixed>|null $attendance_config
 * @property OfferingStatus $status
 * @property MarksWorkflowStatus $marks_workflow_status
 * @property Carbon|null $marks_submitted_at
 * @property Carbon|null $marks_verified_at
 * @property Carbon|null $marks_approved_at
 * @property Carbon|null $marks_locked_at
 * @property string|null $workflow_comment
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Batch $batch
 * @property-read Subject $subject
 * @property-read Semester $semester
 * @property-read User|null $teacher
 * @property-read Track|null $track
 * @property-read AssessmentScheme|null $assessmentScheme
 * @property-read Offering|null $mainOffering
 * @property-read Offering|null $midSheet
 */
#[Fillable([
    'main_offering_id',
    'batch_id',
    'subject_id',
    'semester_id',
    'teacher_id',
    'track_id',
    'assessment_scheme_id',
    'scheme_variant',
    'assessment_type',
    'shift',
    'schedule',
    'room',
    'start_date',
    'end_date',
    'course_duration',
    'class_duration',
    'attendance_config',
    'status',
    'marks_workflow_status',
    'marks_submitted_at',
    'marks_verified_at',
    'marks_approved_at',
    'marks_locked_at',
    'workflow_comment',
])]
class Offering extends Model
{
    /** @use HasFactory<OfferingFactory> */
    use Auditable, HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assessment_type' => OfferingAssessmentType::class,
            'shift' => OfferingShift::class,
            'status' => OfferingStatus::class,
            'marks_workflow_status' => MarksWorkflowStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'attendance_config' => 'array',
            'marks_submitted_at' => 'datetime',
            'marks_verified_at' => 'datetime',
            'marks_approved_at' => 'datetime',
            'marks_locked_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Offering>  $query
     * @return Builder<Offering>
     */
    public function scopeForTeacher(Builder $query, User $user): Builder
    {
        return $query->where('teacher_id', $user->id);
    }

    /**
     * Limit to classes themselves, leaving out the Mid sheets that belong to them.
     *
     * @param  Builder<Offering>  $query
     * @return Builder<Offering>
     */
    public function scopeMain(Builder $query): Builder
    {
        return $query->whereNull('main_offering_id');
    }

    /**
     * Limit to classes the students of one course attend, including classes for the whole batch.
     *
     * @param  Builder<Offering>  $query
     * @return Builder<Offering>
     */
    public function scopeForProgram(Builder $query, Program $program): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->whereDoesntHave('programs')
            ->orWhereHas('programs', fn (Builder $programs) => $programs->whereKey($program->id)));
    }

    /**
     * Limit a teacher to their own classes; every other role sees all of them.
     *
     * @param  Builder<Offering>  $query
     * @return Builder<Offering>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->role === UserRole::Teacher ? $query->where('teacher_id', $user->id) : $query;
    }

    /**
     * Resolve effective assessment scheme (applying any configured variant and Mid-Term filtering).
     */
    public function resolveEffectiveScheme(): ?AssessmentScheme
    {
        $scheme = $this->assessmentScheme;
        if (! $scheme instanceof AssessmentScheme) {
            return null;
        }

        if ($this->scheme_variant !== null && $this->scheme_variant !== '') {
            $scheme = $scheme->variant($this->scheme_variant);
        }

        if ($this->assessment_type === OfferingAssessmentType::MidTerm && $scheme->code !== '2026-mid-term') {
            $midScheme = AssessmentScheme::query()->where('code', '2026-mid-term')->first();
            if ($midScheme instanceof AssessmentScheme) {
                return $midScheme;
            }
        }

        return $scheme;
    }

    /**
     * Whether this class has a separate Mid exam that feeds its Final sheet.
     */
    public function hasMidExam(): bool
    {
        if ($this->assessment_type !== OfferingAssessmentType::Final) {
            return false;
        }

        return isset($this->resolveEffectiveScheme()?->definition['components']['mid']);
    }

    /**
     * The class a Mid sheet belongs to (null on the class itself).
     *
     * @return BelongsTo<Offering, $this>
     */
    public function mainOffering(): BelongsTo
    {
        return $this->belongsTo(self::class, 'main_offering_id');
    }

    /**
     * @return HasOne<Offering, $this>
     */
    public function midSheet(): HasOne
    {
        return $this->hasOne(self::class, 'main_offering_id');
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Semester, $this>
     */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * @return BelongsTo<AssessmentScheme, $this>
     */
    public function assessmentScheme(): BelongsTo
    {
        return $this->belongsTo(AssessmentScheme::class);
    }

    /**
     * @return BelongsToMany<Program, $this>
     */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'offering_program')->withTimestamps();
    }

    /**
     * @return BelongsToMany<Enrollment, $this>
     */
    public function enrollments(): BelongsToMany
    {
        return $this->belongsToMany(Enrollment::class, 'enrollment_offering')
            ->withPivot('status')
            ->withTimestamps();
    }

    /**
     * @return HasMany<AssessmentMark, $this>
     */
    public function assessmentMarks(): HasMany
    {
        return $this->hasMany(AssessmentMark::class);
    }

    /**
     * @return HasMany<OfferingWorkflowLog, $this>
     */
    public function workflowLogs(): HasMany
    {
        return $this->hasMany(OfferingWorkflowLog::class);
    }

    /**
     * @return HasMany<ClassSession, $this>
     */
    public function classSessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    /**
     * @return HasMany<AttendanceMonthlySubmission, $this>
     */
    public function attendanceMonthlySubmissions(): HasMany
    {
        return $this->hasMany(AttendanceMonthlySubmission::class);
    }

    /**
     * @return HasMany<ClassActivity, $this>
     */
    public function classActivities(): HasMany
    {
        return $this->hasMany(ClassActivity::class);
    }

    /**
     * @return HasMany<ActivityComponentMapping, $this>
     */
    public function activityComponentMappings(): HasMany
    {
        return $this->hasMany(ActivityComponentMapping::class);
    }

    /**
     * Resolve effective attendance calculation & capture settings for this offering.
     *
     * @return array{
     *     edit_window_hours: int,
     *     lock_teacher_after_edit_window: bool,
     *     default_session_credit: float,
     *     default_duration_minutes: int,
     *     late_credit_factor: float,
     *     excused_credit_factor: float,
     *     formula: string,
     *     target_held_credit: ?float,
     *     round_precision: int,
     *     round_mode: string
     * }
     */
    public function resolvedAttendanceConfig(): array
    {
        $base = InstituteSetting::current()->resolvedAttendanceSettings();
        $overrides = $this->attendance_config ?? [];

        return [
            ...$base,
            'default_session_credit' => max(0.25, (float) ($overrides['default_session_credit'] ?? $base['default_session_credit'])),
            'default_duration_minutes' => max(15, (int) ($overrides['default_duration_minutes'] ?? $base['default_duration_minutes'])),
            'late_credit_factor' => max(0.0, min(1.0, (float) ($overrides['late_credit_factor'] ?? $base['late_credit_factor']))),
            'excused_credit_factor' => max(0.0, min(1.0, (float) ($overrides['excused_credit_factor'] ?? $base['excused_credit_factor']))),
            'formula' => (string) ($overrides['formula'] ?? $base['formula']),
            'target_held_credit' => isset($overrides['target_held_credit']) && is_numeric($overrides['target_held_credit'])
                ? max(0.25, (float) $overrides['target_held_credit'])
                : null,
            'round_precision' => max(0, min(4, (int) ($overrides['round_precision'] ?? $base['round_precision']))),
            'round_mode' => (string) ($overrides['round_mode'] ?? $base['round_mode']),
        ];
    }
}
