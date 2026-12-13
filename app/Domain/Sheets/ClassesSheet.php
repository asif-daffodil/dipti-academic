<?php

namespace App\Domain\Sheets;

use App\Domain\Offerings\SaveClassAction;
use App\Enums\OfferingShift;
use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Validation\Rule;

final class ClassesSheet extends SheetModule
{
    public function __construct(
        SheetRowReader $rowReader,
        private readonly SaveClassAction $saveClass,
    ) {
        parent::__construct($rowReader);
    }

    public function title(): string
    {
        return 'Classes';
    }

    public function columns(): array
    {
        return [
            ['key' => 'batch', 'label' => 'Batch Number', 'required' => true, 'align' => 'center'],
            ['key' => 'semester', 'label' => 'Semester', 'required' => true],
            ['key' => 'subject_code', 'label' => 'Subject Code', 'required' => true],
            ['key' => 'subject_name', 'label' => 'Subject Name'],
            ['key' => 'teacher_email', 'label' => 'Teacher Email'],
            ['key' => 'shift', 'label' => 'Shift', 'align' => 'center'],
            ['key' => 'programs', 'label' => 'Courses'],
            ['key' => 'schedule', 'label' => 'Class Days & Time'],
        ];
    }

    /**
     * Use real setup records so the demo sheet can be imported as it is.
     */
    public function examples(): array
    {
        $batch = (int) (Batch::query()->max('batch_number') ?? 91);
        $semesters = Semester::query()->orderBy('sequence_order')->limit(2)->pluck('name');
        $subjects = Subject::query()->where('is_project', false)->orderBy('id')->limit(2)->get();
        $teacher = User::query()->where('role', UserRole::Teacher->value)->orderBy('id')->value('email');
        $program = Program::query()->orderBy('id')->value('code');

        $examples = [];
        foreach ([0, 1] as $index) {
            $examples[] = [
                'batch' => $batch,
                'semester' => $semesters[$index] ?? ($index === 0 ? '1st Semester' : '2nd Semester'),
                'subject_code' => $subjects[$index]->code ?? ($index === 0 ? 'PHP101' : 'NODE201'),
                'subject_name' => $subjects[$index]->name ?? ($index === 0 ? 'PHP & MySQL' : 'Node JS'),
                'teacher_email' => $teacher ?? 'demo.teacher1@example.com',
                'shift' => $index === 0 ? 'Morning' : 'Afternoon',
                'programs' => $program ?? 'DSE',
                'schedule' => $index === 0 ? 'Sun, Tue 10:00 AM' : 'Mon, Wed 2:30 PM',
            ];
        }

        return $examples;
    }

    public function records(User $user, array $filters): array
    {
        return array_values(Offering::query()
            ->main()
            ->visibleTo($user)
            ->with(['batch', 'semester', 'subject', 'teacher', 'programs'])
            ->when((int) ($filters['batch_id'] ?? 0) > 0, fn ($query) => $query->where('batch_id', (int) $filters['batch_id']))
            ->when((int) ($filters['semester_id'] ?? 0) > 0, fn ($query) => $query->where('semester_id', (int) $filters['semester_id']))
            ->when((int) ($filters['program_id'] ?? 0) > 0, fn ($query) => $query->forProgram(Program::query()->findOrFail((int) $filters['program_id'])))
            ->orderByDesc('batch_id')
            ->orderBy('semester_id')
            ->orderBy('id')
            ->get()
            ->map(static fn (Offering $class): array => [
                'batch' => $class->batch->batch_number,
                'semester' => $class->semester->name,
                'subject_code' => $class->subject->code,
                'subject_name' => $class->subject->name,
                'teacher_email' => $class->teacher?->email,
                'shift' => $class->shift->label(),
                'programs' => $class->programs->pluck('code')->implode(', '),
                'schedule' => $class->schedule,
            ])->all());
    }

    public function canView(User $user): bool
    {
        return $user->can('viewAny', Offering::class);
    }

    public function canImport(User $user): bool
    {
        return $user->can('create', Offering::class);
    }

    protected function rules(): array
    {
        return [
            'batch' => ['required', 'integer', Rule::exists('batches', 'batch_number')],
            'semester' => ['required', Rule::exists('semesters', 'name')],
            'subject_code' => ['required', Rule::exists('subjects', 'code')],
            'teacher_email' => ['nullable', Rule::exists('users', 'email')->where('is_active', true)],
            'shift' => ['nullable', Rule::in(array_map(static fn (OfferingShift $shift): string => $shift->label(), OfferingShift::cases()))],
            'programs' => ['nullable', function (string $attribute, mixed $value, callable $fail): void {
                $unknown = array_diff($this->programCodes((string) $value), Program::query()->pluck('code')->all());
                if ($unknown !== []) {
                    $fail('Unknown course: '.implode(', ', $unknown).'.');
                }
            }],
            'schedule' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * A class is recognised by its batch, semester, subject and shift; matching rows update it.
     */
    protected function save(array $row, array $options): bool
    {
        $shift = $row['shift'] !== null ? OfferingShift::from(strtolower($row['shift'])) : OfferingShift::Morning;
        $identity = [
            'batch_id' => Batch::query()->where('batch_number', (int) $row['batch'])->value('id'),
            'semester_id' => Semester::query()->where('name', $row['semester'])->value('id'),
            'subject_id' => Subject::query()->where('code', $row['subject_code'])->value('id'),
            'shift' => $shift->value,
        ];

        $class = Offering::query()->main()->where($identity)->first();
        $this->saveClass->execute(
            [...$identity, ...$this->filled([
                'teacher_id' => $row['teacher_email'] !== null
                    ? User::query()->where('email', $row['teacher_email'])->value('id')
                    : null,
                'schedule' => $row['schedule'],
            ])],
            $row['programs'] !== null
                ? array_values(Program::query()->whereIn('code', $this->programCodes($row['programs']))->pluck('id')->all())
                : null,
            $class,
        );

        return $class === null;
    }

    /**
     * @return list<string>
     */
    private function programCodes(string $value): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/[,;\/]+/', $value) ?: [])));
    }
}
