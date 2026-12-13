<?php

use App\Domain\Sheets\SheetDocument;
use App\Domain\Sheets\SheetModuleRegistry;
use App\Domain\Sheets\SheetXlsxExporter;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->superAdmin = User::query()->where('email', 'superadmin@dipti.com.bd')->firstOrFail();
    $this->teacher = User::query()->where('email', 'teacher@dipti.com.bd')->firstOrFail();
});

function xlsxUpload(SheetDocument $document): UploadedFile
{
    return UploadedFile::fake()->createWithContent('sheet.xlsx', app(SheetXlsxExporter::class)->export($document));
}

test('every list offers a demo sheet that imports as it is, an excel export and a print page', function (string $module, array $options) {
    $this->actingAs($this->superAdmin);

    $this->get(route('sheets.demo', $module))->assertOk()->assertDownload();
    $this->get(route('sheets.export', $module))->assertOk()->assertDownload();
    $this->get(route('sheets.print', $module))->assertOk()->assertSee('<table', false);

    $demo = app(SheetModuleRegistry::class)->find($module)->demo();
    $this->post(route('sheets.import', $module), ['file' => xlsxUpload($demo), ...$options])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');
})->with([
    'batches' => ['batches', []],
    'programs' => ['programs', []],
    'course subjects' => ['course-subjects', []],
    'semesters' => ['semesters', []],
    'subjects' => ['subjects', []],
    'teachers' => ['teachers', ['password' => 'Start-Here-2026!']],
    'students' => ['students', []],
    'classes' => ['classes', []],
]);

test('teachers cannot download or import office lists', function () {
    $this->actingAs($this->teacher);

    $this->get(route('sheets.export', 'students'))->assertForbidden();
    $this->get(route('sheets.export', 'teachers'))->assertForbidden();
    foreach (['batches', 'classes', 'students', 'teachers'] as $module) {
        $this->get(route('sheets.demo', $module))->assertForbidden();
        $this->post(route('sheets.import', $module))->assertForbidden();
    }
    $this->get(route('sheets.export', 'unknown'))->assertNotFound();
});

test('an import with a wrong row names the row and saves nothing', function () {
    $sheet = new SheetDocument(
        name: 'Batches',
        titles: ['DIPTI'],
        columns: [['label' => 'Batch Number'], ['label' => 'Intake Year'], ['label' => 'Status']],
        rows: [[120, 2026, 'Ongoing'], ['abc', 2026, 'Ongoing']],
    );

    $this->actingAs($this->superAdmin)->post(route('sheets.import', 'batches'), ['file' => xlsxUpload($sheet)])->assertSessionHasErrors('file');

    expect(session('errors')->first('file'))->toContain('Row ')
        ->and(Batch::query()->where('batch_number', 120)->exists())->toBeFalse();
});

test('a new student joins every class of the batch and a drop-out status reaches the mark sheets', function () {
    $class = Offering::query()->main()->whereHas('subject', fn ($query) => $query->where('code', 'REACT101'))->firstOrFail();
    $details = [
        'student_code' => 'DWEC-260091-77',
        'name' => 'New Learner',
        'status' => 'active',
        'batch_id' => $class->batch_id,
        'program_id' => Program::query()->where('code', 'DWEC')->value('id') ?? $class->programs->firstOrFail()->id,
    ];
    $this->actingAs($this->superAdmin)->post(route('students.store'), $details)->assertSessionHasNoErrors();

    $student = Student::query()->where('student_code', 'DWEC-260091-77')->firstOrFail();
    $this->get(route('offerings.show', $class))->assertInertia(
        fn (AssertableInertia $page) => $page->has('students', 7),
    );

    $dropOut = collect(StudentStatus::cases())
        ->first(fn ($status): bool => EnrollmentStatus::tryFrom($status->value)?->marksCode() === 'DO');
    $this->patch(route('students.update', $student), [...$details, 'status' => $dropOut->value])->assertSessionHasNoErrors();

    expect(Enrollment::query()->where('student_id', $student->id)->firstOrFail()->status->marksCode())->toBe('DO');
});

test('the office manages teacher accounts only, and a blocked teacher cannot sign in', function () {
    $academic = User::query()->where('email', 'academic@dipti.com.bd')->firstOrFail();
    $this->actingAs($academic)->post(route('teachers.store'), [
        'name' => 'New Teacher',
        'email' => 'new.teacher@example.com',
        'password' => 'Start-Here-2026!',
    ])->assertSessionHasNoErrors();

    $teacher = User::query()->where('email', 'new.teacher@example.com')->firstOrFail();
    expect($teacher->role)->toBe(UserRole::Teacher)
        ->and(Hash::check('Start-Here-2026!', $teacher->password))->toBeTrue();

    $this->patch(route('teachers.update', $this->superAdmin), [
        'name' => 'Hijack', 'email' => 'x@example.com', 'is_active' => true, 'password' => 'Start-Here-2026!',
    ])->assertForbidden();
    $this->patch(route('teachers.update', $teacher), [
        'name' => 'New Teacher', 'email' => 'new.teacher@example.com', 'is_active' => false,
    ])->assertSessionHasNoErrors();

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => 'new.teacher@example.com', 'password' => 'Start-Here-2026!']);
    $this->assertGuest();

    $this->actingAs($this->teacher)->get(route('teachers.index'))->assertForbidden();
});

test('the dashboard shows teachers their own classes and the office the submitted sheets', function () {
    $class = Offering::query()->main()->where('teacher_id', $this->teacher->id)->firstOrFail();
    $class->update(['marks_workflow_status' => 'submitted', 'marks_submitted_at' => now()]);

    $this->actingAs($this->teacher)->get(route('dashboard'))->assertInertia(
        fn (AssertableInertia $page) => $page->component('dashboard')
            ->has('classes', Offering::query()->main()->where('teacher_id', $this->teacher->id)->count())
            ->has('sheetsToAccept', 0)
            ->where('totals', null),
    );
    $this->actingAs($this->superAdmin)->get(route('dashboard'))->assertInertia(
        fn (AssertableInertia $page) => $page->has('sheetsToAccept', 1)->where('sheetsToAccept.0.offering_id', $class->id),
    );
});

test('a student file may repeat a student on each subject worksheet and hold program headings', function () {
    $worksheet = fn (string $name) => new SheetDocument(
        name: $name,
        titles: ['DIPTI'],
        columns: [['label' => 'SL'], ['label' => 'ID'], ['label' => 'Student Name'], ['label' => 'Cell no'], ['label' => '1'], ['label' => '2']],
        rows: [['DWEC', null, null, null, 0, 0], [1, 'DWEC-250991-41', 'Repeated Learner', '01700000041', 1, 1]],
    );
    $file = UploadedFile::fake()->createWithContent('attendance.xlsx', app(SheetXlsxExporter::class)->export($worksheet('React'), $worksheet('Node')));

    $this->actingAs($this->superAdmin)->post(route('sheets.import', 'students'), ['file' => $file])->assertSessionHasNoErrors();

    expect(Student::query()->where('student_code', 'DWEC-250991-41')->firstOrFail()->enrollments()->firstOrFail()->batch->batch_number)->toBe(91);
});
