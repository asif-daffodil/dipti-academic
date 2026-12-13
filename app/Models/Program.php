<?php

namespace App\Models;

use App\Enums\ProgramCredentialType;
use App\Models\Concerns\Auditable;
use Database\Factories\ProgramFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property ProgramCredentialType $credential_type
 * @property int|null $duration_months
 * @property bool $has_tracks
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['code', 'name', 'credential_type', 'duration_months', 'has_tracks', 'is_active'])]
class Program extends Model
{
    /** @use HasFactory<ProgramFactory> */
    use Auditable, HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credential_type' => ProgramCredentialType::class,
            'duration_months' => 'integer',
            'has_tracks' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Track, $this>
     */
    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class);
    }

    /**
     * The subjects taught in this course, each in its semester.
     *
     * @return HasMany<ProgramSubject, $this>
     */
    public function programSubjects(): HasMany
    {
        return $this->hasMany(ProgramSubject::class)->whereHas('subject')->whereHas('semester');
    }

    /**
     * @return BelongsToMany<Batch, $this>
     */
    public function batches(): BelongsToMany
    {
        return $this->belongsToMany(Batch::class)->withTimestamps();
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * @return BelongsToMany<Offering, $this>
     */
    public function offerings(): BelongsToMany
    {
        return $this->belongsToMany(Offering::class, 'offering_program')->withTimestamps();
    }
}
