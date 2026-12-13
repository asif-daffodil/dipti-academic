<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Models\Concerns\Auditable;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $batch_number
 * @property string $label
 * @property int|null $intake_year
 * @property int|null $intake_month
 * @property Carbon|null $started_on
 * @property BatchStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['batch_number', 'label', 'intake_year', 'intake_month', 'started_on', 'status'])]
class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use Auditable, HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'batch_number' => 'integer',
            'intake_year' => 'integer',
            'intake_month' => 'integer',
            'started_on' => 'date',
            'status' => BatchStatus::class,
        ];
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * Courses the office added to this batch.
     *
     * @return BelongsToMany<Program, $this>
     */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class)->withTimestamps();
    }

    /**
     * @return HasMany<Offering, $this>
     */
    public function offerings(): HasMany
    {
        return $this->hasMany(Offering::class);
    }
}
