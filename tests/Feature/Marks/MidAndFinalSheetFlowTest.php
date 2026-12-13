<?php

use App\Domain\Offerings\EnsureMidSheetAction;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Domain\Sheets\SheetDocument;
use App\Domain\Sheets\SheetXlsxExporter;
use App\Enums\MarksWorkflowStatus;
use App\Enums\UserRole;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\PublishedResultSnapshot;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->reactClass = Offering::query()->main()->whereHas('subject', fn ($query) => $query->where('code', 'REACT101'))->firstOrFail();
    $this->midSheet = $this->reactClass->midSheet;
    $this->teacher = $this->reactClass->teacher;
    $this->coordinator = User::factory()->withRole(UserRole::CourseCoordinator)->create();
});

/**
 * @param  array<string, int|string>  $scores
 */
function saveMarksForEveryone(User $actor, Offering $sheet, array $scores): TestResponse
{
    $entries = app(OfferingRosterResolver::class)->resolve($sheet)
        ->map(fn ($enrollment): array => ['enrollment_id' => $enrollment->id, 'component_scores' => $scores])
        ->values()->all();

    return test()->actingAs($actor)->from(route('marks.edit', $sheet))->post(route('marks.save', $sheet), ['entries' => $entries]);
}

function uploadedSheet(SheetDocument ...$documents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('marks.xlsx', app(SheetXlsxExporter::class)->export(...$documents));
}

const FINAL_MARKS = ['viva' => 5, 'assignment' => 8, 'presentation' => 10, 'quiz' => 10, 'final_exam' => 25, 'practical' => 15];

test('creating a class adds the batch students and prepares its mid sheet', function () {
    $this->actingAs(User::factory()->withRole(UserRole::AcademicSection)->create())->post(route('offerings.store'), [
        'batch_id' => Batch::query()->where('batch_number', 91)->value('id'),
        'subject_id' => Subject::query()->where('code', 'JS101')->value('id'),
        'semester_id' => Semester::query()->where('code', 'SEM-1')->value('id'),
        'teacher_id' => $this->teacher->id,
        'shift' => 'morning',
    ])->assertSessionHasNoErrors();

    $class = Offering::query()->main()->latest('id')->firstOrFail();

    expect($class->midSheet)->not->toBeNull()
        ->and(app(OfferingRosterResolver::class)->resolve($class))->toHaveCount(6)
        ->and(app(OfferingRosterResolver::class)->resolve($class->midSheet))->toHaveCount(6);

    $this->actingAs($this->teacher)->get(route('offerings.show', $class))->assertInertia(
        fn (AssertableInertia $page) => $page->component('classes/show')->has('students', 6)->where('classHeader.mid.label', 'Open'),
    );
    $this->get(route('offerings.show', $class->midSheet))->assertRedirect(route('offerings.show', $class));
});

test('mid marks flow into the final sheet and cannot be changed there', function () {
    saveMarksForEveryone($this->teacher, $this->midSheet, ['mid' => 18])->assertSessionHasNoErrors();
    saveMarksForEveryone($this->teacher, $this->reactClass, ['mid' => 2, ...FINAL_MARKS])->assertSessionHasNoErrors();

    $marks = AssessmentMark::query()->where('offering_id', $this->reactClass->id)->get();

    expect($marks)->toHaveCount(6)
        ->and($marks->pluck('component_scores.mid')->unique()->all())->toEqual([18]);

    saveMarksForEveryone($this->teacher, $this->midSheet, ['mid' => 'A'])->assertSessionHasNoErrors();

    expect(AssessmentMark::query()->where('offering_id', $this->reactClass->id)->get()->pluck('component_scores.mid')->unique()->all())->toBe(['A']);
});

test('a sheet goes from the teacher to the office, can be sent back, and is then accepted', function () {
    saveMarksForEveryone($this->teacher, $this->midSheet, ['mid' => 18]);
    saveMarksForEveryone($this->teacher, $this->reactClass, FINAL_MARKS);

    $move = fn (User $actor, Offering $sheet, string $action, ?string $comment = null) => $this->actingAs($actor)
        ->post(route('marks.transition', $sheet), ['action' => $action, 'comment' => $comment]);

    // Final waits for Mid
    $move($this->teacher, $this->reactClass, 'submit')->assertSessionHasErrors();
    $move($this->teacher, $this->midSheet, 'submit')->assertSessionHasNoErrors();
    $move($this->teacher, $this->midSheet, 'accept')->assertForbidden();
    saveMarksForEveryone($this->teacher, $this->midSheet, ['mid' => 1])->assertSessionHasErrors();

    $move($this->coordinator, $this->midSheet, 'return', 'Check roll 3')->assertSessionHasNoErrors();
    $this->actingAs($this->teacher)->get(route('marks.edit', $this->midSheet))->assertInertia(
        fn (AssertableInertia $page) => $page->component('classes/marks')
            ->where('sheet.note', 'Check roll 3')
            ->where('abilities.canEdit', true)
            ->where('abilities.canAccept', false),
    );

    foreach ([$this->midSheet, $this->reactClass] as $sheet) {
        $move($this->teacher, $sheet, 'submit')->assertSessionHasNoErrors();
        $move($this->coordinator, $sheet, 'accept')->assertSessionHasNoErrors();
        expect($sheet->refresh()->marks_workflow_status)->toBe(MarksWorkflowStatus::Approved);
    }
});

test('the demo mark sheet can be filled in and imported', function () {
    $this->actingAs($this->teacher)->get(route('marks.demo', $this->midSheet))->assertOk()->assertDownload();

    $roster = app(OfferingRosterResolver::class)->resolve($this->midSheet)->values();
    $file = fn (array $rows, int $classNo) => uploadedSheet(new SheetDocument(
        name: 'Mid',
        titles: ['DIPTI'],
        columns: [['label' => 'SL NO'], ['label' => 'STUDENT ID'], ['label' => 'STUDENT NAME'], ['label' => 'MID TERM MARKS']],
        rows: $rows,
        details: ["Class No: {$classNo}"],
    ));
    $rows = $roster->map(fn ($enrollment, int $index): array => [$index + 1, $enrollment->student->student_code, $enrollment->student->name, $index === 0 ? 'A' : 15])->all();

    $this->post(route('marks.import', $this->midSheet), ['file' => $file($rows, $this->midSheet->id)])->assertSessionHasNoErrors();

    $saved = AssessmentMark::query()->where('offering_id', $this->midSheet->id)->get()->keyBy('enrollment_id');
    expect($saved[$roster[0]->id]->component_scores['mid'])->toBe('A')
        ->and($saved[$roster[1]->id]->component_scores['mid'])->toEqual(15);

    // One wrong mark saves nothing and names the row; a file of another class is refused
    $rows[1][3] = 99;
    $rows[2][3] = 3;
    $this->post(route('marks.import', $this->midSheet), ['file' => $file($rows, $this->midSheet->id)])->assertSessionHasErrors('file');
    expect(session('errors')->first('file'))->toContain('Row ')
        ->and($saved[$roster[2]->id]->refresh()->component_scores['mid'])->toEqual(15);
    $this->post(route('marks.import', $this->midSheet), ['file' => $file($rows, $this->reactClass->id)])->assertSessionHasErrors('file');
});

test('accepted final sheets build the semester and full course result, which can then be published', function () {
    $batch = $this->reactClass->batch;
    $query = ['batch_id' => $batch->id, 'semester_id' => $this->reactClass->semester_id];
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();

    // Takes another program of the batch, so is in no class of this result
    Enrollment::factory()->create(['batch_id' => $batch->id]);

    $this->actingAs($academic)->post(route('results.sheet.publish'), $query)->assertSessionHasErrors('publish');

    saveMarksForEveryone($this->teacher, $this->midSheet, ['mid' => 18]);
    saveMarksForEveryone($this->teacher, $this->reactClass, FINAL_MARKS);
    Offering::query()->whereKey([$this->midSheet->id, $this->reactClass->id])->update(['marks_workflow_status' => MarksWorkflowStatus::Approved->value]);

    foreach ([$query, ['batch_id' => $batch->id]] as $choice) {
        $this->actingAs($academic)->get(route('results.index', $choice))->assertInertia(
            fn (AssertableInertia $page) => $page->component('results/index')
                ->has('results', 1)
                ->has('results.0.sheet.subjects', 1)
                ->has('results.0.sheet.rows', 6)
                ->has('results.0.sheet.pending', 0)
                ->where('results.0.sheet.rows.0.grand_total', 91)
                ->where('results.0.sheet.rows.0.status', 'PASS'),
        );
        $this->get(route('results.sheet.export', $choice))->assertOk()->assertDownload();
        $this->get(route('results.sheet.print', $choice))->assertOk()->assertSee('Grand Total');
    }

    $this->post(route('results.sheet.publish'), $query)->assertSessionHasNoErrors();
    expect(PublishedResultSnapshot::query()->where('batch_id', $batch->id)->where('is_current', true)->count())->toBe(1);

    $this->actingAs($this->teacher)->post(route('results.sheet.publish'), $query)->assertForbidden();
});

test('one workbook fills the final marks of several classes', function () {
    $nodeClass = Offering::query()->main()->whereHas('subject', fn ($query) => $query->where('code', 'NODE201'))->firstOrFail();
    $jsClass = Offering::query()->main()->whereHas('subject', fn ($query) => $query->where('code', 'JS101'))->firstOrFail();
    $query = ['batch_id' => $nodeClass->batch_id, 'semester_id' => $nodeClass->semester_id];
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();

    $this->actingAs($academic)->get(route('results.sheet.demo', $query))->assertOk()->assertDownload();

    $documents = collect([$nodeClass, $jsClass])->map(fn (Offering $class) => new SheetDocument(
        name: "Class {$class->id}",
        titles: ['DIPTI'],
        columns: [['label' => 'STUDENT ID'], ['label' => 'VIVA'], ['label' => 'FINAL EXAM']],
        rows: app(OfferingRosterResolver::class)->resolve($class)->map(fn ($enrollment): array => [$enrollment->student->student_code, 4, 20])->values()->all(),
        details: ["Class No: {$class->id}"],
    ));

    $this->post(route('results.sheet.import', $query), ['file' => uploadedSheet(...$documents)])->assertSessionHasNoErrors();

    foreach ([$nodeClass, $jsClass] as $class) {
        $active = AssessmentMark::query()->where('offering_id', $class->id)->whereNull('status_code')->get();
        expect($active)->not->toBeEmpty()
            ->and($active->pluck('component_scores.viva')->unique()->all())->toEqual([4]);
    }
});

test('a project class has no mid sheet', function () {
    $project = Offering::factory()->create([
        'subject_id' => Subject::factory()->create(['is_project' => true])->id,
        'assessment_scheme_id' => AssessmentScheme::query()->where('code', 'legacy-2019-project')->value('id'),
    ]);

    expect(app(EnsureMidSheetAction::class)->execute($project))->toBeNull();
    $this->actingAs($this->coordinator)->get(route('offerings.mid', $project))->assertNotFound();
});
