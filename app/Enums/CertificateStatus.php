<?php

namespace App\Enums;

enum CertificateStatus: string
{
    case Valid = 'valid';
    case Revoked = 'revoked';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Valid => 'VALID',
            self::Revoked => 'REVOKED',
            self::Superseded => 'SUPERSEDED',
        };
    }
}
