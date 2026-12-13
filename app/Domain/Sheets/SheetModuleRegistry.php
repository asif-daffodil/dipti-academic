<?php

namespace App\Domain\Sheets;

use Illuminate\Contracts\Container\Container;

final class SheetModuleRegistry
{
    /** @var array<string, class-string<SheetModule>> */
    private const array MODULES = [
        'batches' => BatchesSheet::class,
        'classes' => ClassesSheet::class,
        'course-subjects' => CourseSubjectsSheet::class,
        'programs' => ProgramsSheet::class,
        'semesters' => SemestersSheet::class,
        'students' => StudentsSheet::class,
        'subjects' => SubjectsSheet::class,
        'teachers' => TeachersSheet::class,
    ];

    public function __construct(
        private readonly Container $container,
    ) {}

    public function find(string $key): SheetModule
    {
        abort_unless(isset(self::MODULES[$key]), 404);

        return $this->container->make(self::MODULES[$key]);
    }
}
