<?php

namespace App\Domain\Sheets;

use App\Models\Program;
use App\Models\ProgramSubject;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Which subjects each course has in each semester.
 */
final class CourseSubjectsSheet extends SheetModule
{
    public function title(): string
    {
        return 'Course Subjects';
    }

    public function columns(): array
    {
        return [
            ['key' => 'course', 'label' => 'Course Code', 'required' => true],
            ['key' => 'semester', 'label' => 'Semester', 'required' => true],
            ['key' => 'subject_code', 'label' => 'Subject Code', 'required' => true],
            ['key' => 'subject_name', 'label' => 'Subject Name'],
        ];
    }

    /**
     * Use real setup records so the demo sheet can be imported as it is.
     */
    public function examples(): array
    {
        $course = Program::query()->orderBy('id')->value('code') ?? 'DSE';
        $semesters = Semester::query()->orderBy('sequence_order')->limit(2)->pluck('name');
        $subjects = Subject::query()->orderBy('id')->limit(4)->get();

        return array_values($subjects->map(static fn (Subject $subject, int $index): array => [
            'course' => $course,
            'semester' => $semesters[$index < 2 ? 0 : 1] ?? '1st Semester',
            'subject_code' => $subject->code,
            'subject_name' => $subject->name,
        ])->all());
    }

    public function records(User $user, array $filters): array
    {
        $programId = (int) ($filters['program_id'] ?? 0);

        return array_values(ProgramSubject::query()
            ->with(['program', 'semester', 'subject'])
            ->whereHas('program')
            ->whereHas('subject')
            ->whereHas('semester')
            ->when($programId > 0, fn ($query) => $query->where('program_id', $programId))
            ->get()
            ->sortBy([
                static fn (ProgramSubject $a, ProgramSubject $b): int => $a->program->code <=> $b->program->code,
                static fn (ProgramSubject $a, ProgramSubject $b): int => $a->semester->sequence_order <=> $b->semester->sequence_order,
                static fn (ProgramSubject $a, ProgramSubject $b): int => $a->id <=> $b->id,
            ])
            ->map(static fn (ProgramSubject $item): array => [
                'course' => $item->program->code,
                'semester' => $item->semester->name,
                'subject_code' => $item->subject->code,
                'subject_name' => $item->subject->name,
            ])->all());
    }

    public function canView(User $user): bool
    {
        return $user->can('viewAny', Program::class);
    }

    public function canImport(User $user): bool
    {
        return $user->can('create', Program::class);
    }

    protected function rules(): array
    {
        return [
            'course' => ['required', Rule::exists('programs', 'code')->whereNull('deleted_at')],
            'semester' => ['required', Rule::exists('semesters', 'name')],
            'subject_code' => ['required', 'string', 'max:32'],
            'subject_name' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * A subject that is not in the Subjects list yet is added there when the row gives its name.
     */
    protected function save(array $row, array $options): bool
    {
        $subject = $this->findOrNew(Subject::class, ['code' => strtoupper((string) $row['subject_code'])]);
        if (! $subject->exists) {
            if ($row['subject_name'] === null) {
                throw ValidationException::withMessages([
                    'subject_name' => "Subject {$row['subject_code']} is new, so write its name too.",
                ]);
            }
            $subject->name = $row['subject_name'];
        }
        $subject->save();

        return ProgramSubject::query()->firstOrCreate([
            'program_id' => Program::query()->where('code', $row['course'])->value('id'),
            'semester_id' => Semester::query()->where('name', $row['semester'])->value('id'),
            'subject_id' => $subject->id,
        ])->wasRecentlyCreated;
    }
}
