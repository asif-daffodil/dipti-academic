<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\ProgramSubjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One subject of a course (program), taught in one semester.
 *
 * @property int $id
 * @property int $program_id
 * @property int $subject_id
 * @property int $semester_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['program_id', 'subject_id', 'semester_id'])]
class ProgramSubject extends Model
{
    /** @use HasFactory<ProgramSubjectFactory> */
    use Auditable, HasFactory;

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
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
}
