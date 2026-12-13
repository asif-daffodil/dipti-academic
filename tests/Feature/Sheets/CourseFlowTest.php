<?php

use App\Domain\Offerings\OfferingRosterResolver;
use App\Domain\Sheets\SheetDocument;
use App\Domain\Sheets\SheetXlsxExporter;
use App\Enums\MarksWorkflowStatus;
use App\Enums\UserRole;
use App\Models\AssessmentMark;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\ProgramSubject;
use App\Models\PublishedResultSnapshot;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->office = User::factory()->withRole(UserRole::AcademicSection)->create();
    $this->teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $this->batch = Batch::factory()->create();
    $this->course = Program::factory()->create();
    $this->otherCourse = Program::factory()->create();
    $this->semester = Semester::query()->where('code', 'SEM-1')->firstOrFail();
    $this->php = Subject::factory()->create(['name' => 'PHP', 'is_project' => false]);
    $this->student = Enrollment::factory()->create(['batch_id' => $this->batch->id, 'program_id' => $this->course->id]);
    $this->otherStudent = Enrollment::factory()->create(['batch_id' => $this->batch->id, 'program_id' => $this->otherCourse->id]);
});

test('the office sets the subjects of a course by semester', function () {
    $subject = ['semester_id' => $this->semester->id, 'subject_id' => $this->php->id];

    $this->actingAs($this->teacher)->post(route('programs.subjects.store', $this->course), $subject)->assertForbidden();

    $this->actingAs($this->office)->post(route('programs.subjects.store', $this->course), $subject)->assertSessionHasNoErrors();
    $this->post(route('programs.subjects.store', $this->course), $subject)->assertSessionHasErrors('subject_id');
    $this->get(route('programs.show', $this->course))->assertInertia(
        fn (AssertableInertia $page) => $page->component('programs/show')->has('subjects', 1)->where('subjects.0.name', 'PHP'),
    );

    $added = $this->course->programSubjects()->firstOrFail();
    $this->delete(route('programs.subjects.destroy', [$this->otherCourse, $added]))->assertNotFound();
    $this->delete(route('programs.subjects.destroy', [$this->course, $added]))->assertSessionHasNoErrors();
    expect($this->course->programSubjects()->count())->toBe(0);
});

test('a course subject sheet adds subjects that are new and refuses one without a name', function () {
    $upload = fn (array $row): UploadedFile => UploadedFile::fake()->createWithContent('subjects.xlsx', app(SheetXlsxExporter::class)->export(new SheetDocument(
        name: 'Course Subjects',
        titles: ['DIPTI'],
        columns: [['label' => 'Course Code'], ['label' => 'Semester'], ['label' => 'Subject Code'], ['label' => 'Subject Name']],
        rows: [$row],
    )));
    $this->actingAs($this->office);

    $this->post(route('sheets.import', 'course-subjects'), ['file' => $upload([$this->course->code, $this->semester->name, 'LAR301', ''])])
        ->assertSessionHasErrors('file');
    $this->post(route('sheets.import', 'course-subjects'), ['file' => $upload([$this->course->code, $this->semester->name, 'LAR301', 'Laravel'])])
        ->assertSessionHasNoErrors();

    expect($this->course->programSubjects()->firstOrFail()->subject->name)->toBe('Laravel');
});

test('choosing a teacher for a course subject makes the class with only the students of that course', function () {
    $item = ProgramSubject::factory()->create(['program_id' => $this->course->id, 'subject_id' => $this->php->id, 'semester_id' => $this->semester->id]);
    $choice = [$this->batch, $this->course];
    $save = fn (array $row) => $this->post(route('batches.courses.plan', $choice), ['items' => [['program_subject_id' => $item->id, ...$row]]]);

    $this->actingAs($this->teacher);
    $save(['teacher_id' => $this->teacher->id])->assertForbidden();

    $this->actingAs($this->office)->get(route('batches.courses.show', $choice))->assertInertia(
        fn (AssertableInertia $page) => $page->component('batches/course')->has('plan', 1)->where('plan.0.class', null)->where('studentsCount', 1),
    );
    $save(['teacher_id' => null])->assertSessionHasNoErrors();
    expect(Offering::query()->where('batch_id', $this->batch->id)->exists())->toBeFalse();

    $save(['teacher_id' => $this->teacher->id])->assertSessionHasNoErrors();
    $class = Offering::query()->main()->where('batch_id', $this->batch->id)->sole();

    expect($class->teacher_id)->toBe($this->teacher->id)
        ->and($class->midSheet?->teacher_id)->toBe($this->teacher->id)
        ->and(app(OfferingRosterResolver::class)->resolve($class)->modelKeys())->toBe([$this->student->id]);

    // Saving an old copy of the page does not make the class twice; a new teacher reaches the Mid sheet too
    $save(['teacher_id' => $this->teacher->id])->assertSessionHasErrors('items');
    $newTeacher = User::factory()->withRole(UserRole::Teacher)->create();
    $save(['offering_id' => $class->id, 'teacher_id' => $newTeacher->id])->assertSessionHasNoErrors();
    expect($class->refresh()->teacher_id)->toBe($newTeacher->id)
        ->and($class->midSheet->teacher_id)->toBe($newTeacher->id);
});

test('a batch lists its courses, and only a course without students or classes can be removed', function () {
    $newCourse = Program::factory()->create();
    $url = route('batches.courses.store', $this->batch);

    $this->actingAs($this->teacher)->post($url, ['program_id' => $newCourse->id])->assertForbidden();
    $this->actingAs($this->office)->post($url, ['program_id' => $newCourse->id])->assertSessionHasNoErrors();

    // Courses that came in with students are listed without being added by hand
    $this->get(route('batches.show', $this->batch))->assertInertia(
        fn (AssertableInertia $page) => $page->component('batches/show')->has('courses', 3),
    );

    $this->delete(route('batches.courses.destroy', [$this->batch, $this->course]))->assertSessionHasErrors('program_id');
    $this->delete(route('batches.courses.destroy', [$this->batch, $newCourse]))->assertSessionHasNoErrors();
    $this->get(route('batches.show', $this->batch))->assertInertia(fn (AssertableInertia $page) => $page->has('courses', 2));
});

test('a class whose subject is not on the course list is still shown under the course', function () {
    $class = Offering::factory()->create(['batch_id' => $this->batch->id, 'subject_id' => $this->php->id, 'semester_id' => $this->semester->id]);

    $this->actingAs($this->office)->get(route('batches.courses.show', [$this->batch, $this->course]))->assertInertia(
        fn (AssertableInertia $page) => $page->has('plan', 1)->where('plan.0.class.id', $class->id)->where('plan.0.program_subject_id', null),
    );
});

test('each course gets its own result and is published only when every subject has an accepted sheet', function () {
    $subjects = [$this->php, Subject::factory()->create(['name' => 'MySQL', 'is_project' => false])];
    $items = collect($subjects)->map(fn (Subject $subject) => ProgramSubject::factory()->create([
        'program_id' => $this->course->id, 'subject_id' => $subject->id, 'semester_id' => $this->semester->id,
    ]));
    $plan = fn (ProgramSubject $item) => $this->actingAs($this->office)->post(route('batches.courses.plan', [$this->batch, $this->course]), [
        'items' => [['program_subject_id' => $item->id, 'teacher_id' => $this->teacher->id]],
    ])->assertSessionHasNoErrors();
    $accept = function (): void {
        foreach (Offering::query()->main()->where('batch_id', $this->batch->id)->get() as $class) {
            AssessmentMark::query()->updateOrCreate(
                ['offering_id' => $class->id, 'enrollment_id' => $this->student->id],
                ['component_scores' => ['attendance' => 7, 'mid' => 18, 'viva' => 5, 'assignment' => 8, 'presentation' => 10, 'quiz' => 10, 'final_exam' => 25, 'practical' => 15]],
            );
            $class->update(['marks_workflow_status' => MarksWorkflowStatus::Approved]);
        }
    };
    $query = ['batch_id' => $this->batch->id, 'semester_id' => $this->semester->id, 'program_id' => $this->course->id];

    $plan($items[0]);
    $accept();
    $this->get(route('results.index', $query))->assertInertia(
        fn (AssertableInertia $page) => $page->has('results.0.sheet.rows', 1)
            ->where('results.0.sheet.rows.0.student_id', $this->student->student_id)
            ->where('results.0.sheet.missing.0.subject', 'MySQL'),
    );
    $this->post(route('results.sheet.publish'), $query)->assertSessionHasErrors('publish');

    $plan($items[1]);
    $accept();
    $this->get(route('results.index', ['batch_id' => $this->batch->id]))->assertInertia(
        fn (AssertableInertia $page) => $page->where('filters.program_id', null)
            ->has('results', 1)
            ->where('results.0.program.id', $this->course->id)
            ->has('results.0.sheet.subjects', 2)
            ->has('results.0.sheet.missing', 0),
    );
    $this->get(route('results.sheet.print', $query))->assertOk()->assertSee($this->course->name);
    $this->post(route('results.sheet.publish'), $query)->assertSessionHasNoErrors();

    $snapshot = PublishedResultSnapshot::query()->where('batch_id', $this->batch->id)->sole();
    expect($snapshot->program_id)->toBe($this->course->id)
        ->and(array_column($snapshot->payload['students'], 'student_id'))->toBe([$this->student->student_id]);
});
