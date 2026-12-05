<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $result_run_id
 * @property int $enrollment_id
 * @property int $student_id
 * @property array<int, array<string, mixed>> $subject_results
 * @property float $grand_total
 * @property float $max_total
 * @property float $average
 * @property string $grade
 * @property bool $passed
 * @property string|null $status_code
 * @property list<string>|null $reasons
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'result_run_id',
    'enrollment_id',
    'student_id',
    'subject_results',
    'grand_total',
    'max_total',
    'average',
    'grade',
    'passed',
    'status_code',
    'reasons',
])]
class StudentSemesterResult extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_results' => 'array',
            'grand_total' => 'float',
            'max_total' => 'float',
            'average' => 'float',
            'passed' => 'boolean',
            'reasons' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ResultRun, $this>
     */
    public function resultRun(): BelongsTo
    {
        return $this->belongsTo(ResultRun::class);
    }

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
