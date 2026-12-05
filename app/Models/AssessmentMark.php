<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\AssessmentMarkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $offering_id
 * @property int $enrollment_id
 * @property array<string, int|float|string|null> $component_scores
 * @property string|null $status_code
 * @property float|null $attendance_auto_score
 * @property string|null $attendance_override_reason
 * @property array<string, mixed>|null $computed_result
 * @property float|null $total_score
 * @property string|null $grade
 * @property bool|null $passed
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'offering_id',
    'enrollment_id',
    'component_scores',
    'status_code',
    'attendance_auto_score',
    'attendance_override_reason',
    'computed_result',
    'total_score',
    'grade',
    'passed',
    'updated_by',
])]
class AssessmentMark extends Model
{
    /** @use HasFactory<AssessmentMarkFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'component_scores' => 'array',
            'attendance_auto_score' => 'float',
            'computed_result' => 'array',
            'total_score' => 'float',
            'passed' => 'boolean',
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
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
