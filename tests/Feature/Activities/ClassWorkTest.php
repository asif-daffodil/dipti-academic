<?php

use App\Domain\Offerings\OfferingRosterResolver;
use App\Domain\Sheets\SheetDocument;
use App\Domain\Sheets\SheetXlsxExporter;
use App\Enums\ActivityType;
use App\Enums\MarksWorkflowStatus;
use App\Enums\UserRole;
use App\Models\AssessmentMark;
use App\Models\ClassActivity;
use App\Models\Offering;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->class = Offering::query()->main()->whereHas('subject', fn ($query) => $query->where('code', 'REACT101'))->firstOrFail();
    $this->class->classActivities()->delete();
    $this->students = app(OfferingRosterResolver::class)->resolve($this->class)->values();
    $this->tests = [$this->class, 'class-tests'];
    $this->actingAs($this->class->teacher);

    $this->addTest = function (string $title, int $max): ClassActivity {
        $this->post(route('class-work.items.store', $this->tests), ['title' => $title, 'date' => '2026-12-01', 'max' => $max])->assertSessionHasNoErrors();

        return ClassActivity::query()->latest('id')->firstOrFail();
    };
    $this->finalMarks = fn (int $student): array => AssessmentMark::query()
        ->where('offering_id', $this->class->id)
        ->where('enrollment_id', $this->students[$student]->id)
        ->firstOrFail()->component_scores;
});

test('class test marks become the quiz mark of the final sheet', function () {
    [$first, $second] = [($this->addTest)('Class test 1', 10), ($this->addTest)('Class test 2', 30)];
    [$a, $b] = [$this->students[0]->id, $this->students[1]->id];

    expect($first->type)->toBe(ActivityType::Quiz);

    // Only a marked test counts: 8 of 10 is 8 of 10 on the Final sheet
    $this->post(route('class-work.save', $this->tests), ['marks' => [$first->id => [$a => '8', $b => 'a']]])->assertSessionHasNoErrors();
    expect(($this->finalMarks)(0)['quiz'])->toEqual(8)
        ->and(($this->finalMarks)(1)['quiz'])->toEqual(0);

    // 8 + 12 of 40
    $this->post(route('class-work.save', $this->tests), ['marks' => [$second->id => [$a => 12]]])->assertSessionHasNoErrors();
    expect(($this->finalMarks)(0)['quiz'])->toEqual(5);

    $this->get(route('class-work.show', $this->tests))->assertInertia(
        fn (AssertableInertia $page) => $page->component('classes/work')
            ->has('sheet.items', 2)
            ->where('sheet.rows.0.marks', [8, 12])
            ->where('sheet.rows.1.marks', ['A', null]),
    );

    // The Final sheet shows the column as filled in and ignores a typed value
    $this->get(route('marks.edit', $this->class))->assertInertia(
        fn (AssertableInertia $page) => $page->where('components', fn ($components) => collect($components)->firstWhere('key', 'quiz')['source'] === 'quiz'
            && collect($components)->firstWhere('key', 'assignment')['source'] === null),
    );
    $this->post(route('marks.save', $this->class), ['entries' => [['enrollment_id' => $a, 'component_scores' => ['quiz' => 1, 'viva' => 4]]]])->assertSessionHasNoErrors();
    expect(($this->finalMarks)(0))->toMatchArray(['quiz' => 5, 'viva' => 4]);

    // An emptied cell and a deleted test take their marks away again
    $this->post(route('class-work.save', $this->tests), ['marks' => [$second->id => [$a => null]]])->assertSessionHasNoErrors();
    expect(($this->finalMarks)(0)['quiz'])->toEqual(8);
    $this->delete(route('class-work.items.destroy', [...$this->tests, $first]))->assertSessionHasNoErrors();
    expect(($this->finalMarks)(0)['quiz'])->toBeNull()
        ->and(($this->finalMarks)(0)['viva'])->toEqual(4);
});

test('wrong marks, other teachers and submitted sheets are refused', function () {
    $item = ($this->addTest)('Class test 1', 10);
    $marks = fn (int|string $value): array => ['marks' => [$item->id => [$this->students[0]->id => $value]]];

    $this->post(route('class-work.save', $this->tests), $marks(11))->assertSessionHasErrors('marks');
    $this->post(route('class-work.save', $this->tests), $marks('good'))->assertSessionHasErrors('marks');
    expect($item->submissions()->count())->toBe(0);

    $this->post(route('class-work.save', $this->tests), $marks(9))->assertSessionHasNoErrors();
    $this->patch(route('class-work.items.update', [...$this->tests, $item]), ['title' => 'Class test 1', 'max' => 5])->assertSessionHasErrors('max');
    $this->delete(route('class-work.items.destroy', [$this->class, 'assignments', $item]))->assertNotFound();

    $this->class->update(['marks_workflow_status' => MarksWorkflowStatus::Submitted]);
    $this->post(route('class-work.save', $this->tests), $marks(10))->assertSessionHasErrors('marks');

    $this->actingAs(User::factory()->withRole(UserRole::Teacher)->create());
    $this->get(route('class-work.show', $this->tests))->assertForbidden();
    $this->post(route('class-work.save', $this->tests), $marks(10))->assertForbidden();
});

test('marks can be imported, and a new column in the file adds the assignment', function () {
    $sheet = [$this->class, 'assignments'];
    $upload = fn (array $headings, array $rows, ?int $classNo = null): UploadedFile => UploadedFile::fake()->createWithContent('work.xlsx', app(SheetXlsxExporter::class)->export(new SheetDocument(
        name: 'Assignments',
        titles: ['DIPTI'],
        columns: array_map(fn (string $label): array => ['label' => $label], ['SL NO', 'STUDENT ID', 'STUDENT NAME', ...$headings]),
        rows: $rows,
        details: ['Class No: '.($classNo ?? $this->class->id)],
    )));
    $row = fn (int $student, int|string ...$marks): array => [$student + 1, $this->students[$student]->student->student_code, 'Name', ...$marks];

    $this->post(route('class-work.import', $sheet), ['file' => $upload(['Assignment 1 (10)'], [$row(0, 99)])])->assertSessionHasErrors('file');
    $this->post(route('class-work.import', $sheet), ['file' => $upload(['Assignment 1 (10)'], [$row(0, 9)], 999)])->assertSessionHasErrors('file');
    expect($this->class->classActivities()->count())->toBe(0);

    $this->post(route('class-work.import', $sheet), ['file' => $upload(['Assignment 1 (10)', 'Assignment 2 (10)'], [$row(0, 10, ''), $row(1, 'A', '')])])->assertSessionHasNoErrors();

    $assignment = $this->class->classActivities()->sole();
    expect($assignment->title)->toBe('Assignment 1')
        ->and($assignment->submissions()->count())->toBe(2)
        ->and(($this->finalMarks)(0)['assignment'])->toEqual(8);

    foreach (['demo', 'export'] as $download) {
        $this->get(route("class-work.{$download}", $sheet))->assertOk()->assertDownload();
    }
    $this->get(route('class-work.print', $sheet))->assertOk()->assertSee('Assignment 1 (10)');
});
