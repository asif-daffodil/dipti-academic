<?php

namespace App\Enums;

enum CertificateTemplateType: string
{
    case Diploma = 'diploma';
    case Certificate = 'certificate';

    public function label(): string
    {
        return match ($this) {
            self::Diploma => 'Diploma',
            self::Certificate => 'Certificate',
        };
    }

    public static function fromCredentialType(ProgramCredentialType $credentialType): self
    {
        return match ($credentialType) {
            ProgramCredentialType::Diploma, ProgramCredentialType::Pgd => self::Diploma,
            ProgramCredentialType::Certificate, ProgramCredentialType::ShortCourse, ProgramCredentialType::Other => self::Certificate,
        };
    }
}
