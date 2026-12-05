<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $certificate_id
 * @property string $queried_identifier
 * @property string $outcome
 * @property bool $integrity_valid
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $verified_at
 * @property-read Certificate|null $certificate
 */
#[Fillable([
    'certificate_id',
    'queried_identifier',
    'outcome',
    'integrity_valid',
    'ip_address',
    'user_agent',
    'verified_at',
])]
class CertificateVerificationLog extends Model
{
    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'integrity_valid' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Certificate, $this>
     */
    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class);
    }
}
