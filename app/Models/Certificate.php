<?php

namespace App\Models;

use App\Enums\CertificateStatus;
use App\Enums\CertificateTemplateType;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $certificate_number
 * @property string $verification_code
 * @property int $student_id
 * @property int $enrollment_id
 * @property int $program_id
 * @property int $batch_id
 * @property int $published_result_snapshot_id
 * @property CertificateTemplateType $template_type
 * @property CertificateStatus $status
 * @property int $version
 * @property bool $is_current
 * @property string $student_code
 * @property string $student_name
 * @property string $program_code
 * @property string $program_name
 * @property string $batch_label
 * @property string $grade
 * @property string $hmac_sha256
 * @property string $pdf_sha256
 * @property string $file_path
 * @property array<string, mixed> $payload
 * @property int|null $issued_by
 * @property Carbon $issued_at
 * @property int|null $revoked_by
 * @property Carbon|null $revoked_at
 * @property string|null $revocation_reason
 * @property int|null $supersedes_certificate_id
 * @property string|null $reissue_reason
 * @property int $reprint_count
 * @property Carbon|null $last_reprinted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Student $student
 * @property-read Enrollment $enrollment
 * @property-read Program $program
 * @property-read Batch $batch
 * @property-read PublishedResultSnapshot $publishedResultSnapshot
 * @property-read User|null $issuedBy
 * @property-read User|null $revokedBy
 * @property-read Certificate|null $supersedesCertificate
 * @property-read Certificate|null $supersededBy
 */
#[Fillable([
    'certificate_number',
    'verification_code',
    'student_id',
    'enrollment_id',
    'program_id',
    'batch_id',
    'published_result_snapshot_id',
    'template_type',
    'status',
    'version',
    'is_current',
    'student_code',
    'student_name',
    'program_code',
    'program_name',
    'batch_label',
    'grade',
    'hmac_sha256',
    'pdf_sha256',
    'file_path',
    'payload',
    'issued_by',
    'issued_at',
    'revoked_by',
    'revoked_at',
    'revocation_reason',
    'supersedes_certificate_id',
    'reissue_reason',
    'reprint_count',
    'last_reprinted_at',
])]
class Certificate extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template_type' => CertificateTemplateType::class,
            'status' => CertificateStatus::class,
            'version' => 'integer',
            'is_current' => 'boolean',
            'payload' => 'array',
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
            'reprint_count' => 'integer',
            'last_reprinted_at' => 'datetime',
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
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return BelongsTo<PublishedResultSnapshot, $this>
     */
    public function publishedResultSnapshot(): BelongsTo
    {
        return $this->belongsTo(PublishedResultSnapshot::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /**
     * @return BelongsTo<Certificate, $this>
     */
    public function supersedesCertificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class, 'supersedes_certificate_id');
    }

    /**
     * @return HasOne<Certificate, $this>
     */
    public function supersededBy(): HasOne
    {
        return $this->hasOne(Certificate::class, 'supersedes_certificate_id');
    }

    /**
     * @return HasMany<CertificateVerificationLog, $this>
     */
    public function verificationLogs(): HasMany
    {
        return $this->hasMany(CertificateVerificationLog::class);
    }
}
