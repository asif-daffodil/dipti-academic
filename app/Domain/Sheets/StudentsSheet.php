<?php

namespace App\Domain\Sheets;

use App\Domain\Roster\CommitRosterImportAction;
use App\Domain\Roster\PreviewRosterImportAction;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

/**
 * Students use DIPTI's own roster reader on import, so the messy real attendance sheets work as well
 * as the demo sheet.
 */
final class StudentsSheet extends SheetModule
{
    public function __construct(
        SheetRowReader $rowReader,
        private readonly PreviewRosterImportAction $previewRoster,
        private readonly CommitRosterImportAction $commitRoster,
    ) {
        parent::__construct($rowReader);
    }

    public function title(): string
    {
        return 'Students';
    }

    public function columns(): array
    {
        return [
            ['key' => 'student_code', 'label' => 'Student ID', 'required' => true],
            ['key' => 'name', 'label' => 'Student Name', 'required' => true],
            ['key' => 'phone', 'label' => 'Cell no'],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'program', 'label' => 'Program'],
            ['key' => 'batch', 'label' => 'Batch', 'align' => 'center'],
            ['key' => 'status', 'label' => 'Class Status', 'align' => 'center'],
        ];
    }

    /**
     * Use a real program and batch so the demo sheet can be imported as it is.
     */
    public function examples(): array
    {
        $program = Program::query()->orderBy('id')->value('code') ?? 'DSE';
        $batch = (int) (Batch::query()->max('batch_number') ?? 91);
        $prefix = sprintf('%s-%s%04d', $program, now()->format('y'), $batch);

        return [
            ['student_code' => "{$prefix}-51", 'name' => 'Demo Student One', 'phone' => '01700000001', 'email' => 'demo.student1@example.com', 'program' => $program, 'batch' => $batch, 'status' => 'Physical'],
            ['student_code' => "{$prefix}-52", 'name' => 'Demo Student Two', 'phone' => '01700000002', 'email' => 'demo.student2@example.com', 'program' => $program, 'batch' => $batch, 'status' => 'Online'],
        ];
    }

    public function records(User $user, array $filters): array
    {
        $batchId = (int) ($filters['batch_id'] ?? 0);

        return array_values(Enrollment::query()
            ->with(['student', 'program', 'batch'])
            ->whereHas('student')
            ->when($batchId > 0, fn ($query) => $query->where('enrollments.batch_id', $batchId))
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderBy('students.student_code')
            ->select('enrollments.*')
            ->get()
            ->map(static fn (Enrollment $enrollment): array => [
                'student_code' => $enrollment->student->student_code,
                'name' => $enrollment->student->name,
                'phone' => $enrollment->student->phone,
                'email' => $enrollment->student->email,
                'program' => $enrollment->program->code,
                'batch' => $enrollment->batch->batch_number,
                'status' => $enrollment->status->marksCode() ?? $enrollment->study_mode->label(),
            ])->all());
    }

    public function canView(User $user): bool
    {
        return $user->can('export-students');
    }

    public function canImport(User $user): bool
    {
        return $user->can('import', Student::class);
    }

    public function import(string $path, string $filename, array $options): string
    {
        try {
            $preview = $this->previewRoster->execute($path, $filename);
        } catch (RuntimeException) {
            throw ValidationException::withMessages([
                'file' => 'This file could not be read. Save it as an Excel (.xlsx) file and try again.',
            ]);
        }

        $this->failWith(array_map(
            static fn (array $error): string => "{$error['sheet']}, row {$error['row_number']}: {$error['message']}",
            $preview['errors'],
        ));
        if ($preview['rows'] === []) {
            $this->failWith(['No student was found. Every row needs a Student ID such as DSE-260091-01.']);
        }

        $result = $this->commitRoster->execute($path, $filename);

        return "Students: {$result['created_students']} added, {$result['updated_students']} updated.";
    }

    protected function rules(): array
    {
        return [];
    }

    protected function save(array $row, array $options): bool
    {
        throw new LogicException('Students are imported through the roster reader.');
    }
}
