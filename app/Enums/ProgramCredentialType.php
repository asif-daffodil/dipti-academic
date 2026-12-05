<?php

namespace App\Enums;

enum ProgramCredentialType: string
{
    case Diploma = 'diploma';
    case Certificate = 'certificate';
    case Pgd = 'pgd';
    case ShortCourse = 'short_course';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Diploma => 'Diploma',
            self::Certificate => 'Certificate',
            self::Pgd => 'Post Graduate Diploma',
            self::ShortCourse => 'Short Course',
            self::Other => 'Other',
        };
    }
}
