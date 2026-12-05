<?php

use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Support\Spreadsheets\XlsxWriter;
use Database\Seeders\AssessmentSchemeSeeder;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->seed(AssessmentSchemeSeeder::class);
});

test('roster importer handles swapped ID/Name headers, missing leading zero phones, duplicates, and bad phones on dry-run and commit', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    Batch::factory()->create(['batch_number' => 95, 'label' => 'Batch 95']);
    Program::factory()->create(['code' => 'DSE']);

    // Build synthetic anonymized XLSX imitating DIPTI attendance sheet layout quirks:
    // Header at row 4, swapped Student Name / Student ID columns, numeric float phone without leading 0,
    // non-email string in Email cell, duplicate ID, bad phone, and trailing summary footer.
    $writer = new XlsxWriter;
    $xlsxBytes = $writer->toBinary([
        [
            'name' => 'B95-Roster',
            'rows' => [
                [['value' => 'Cohort Roster Sheet', 'style' => 1]],
                [],
                [],
                ['SL', 'Student ID', 'Student Name', 'Phone', 'Email', 'Mode'], // Inverted: Name in ID col, ID in Name col!
                [1, 'Synthetic Student Alpha', 'DSE-260095-01', 1711112222, 'alpha@example.invalid', 'Physical'],
                [2, 'Synthetic Student Beta', 'DSE-260095-02', '+880 1811-223344', 'Online Evening', 'Online'], // Non-email note in email col
                [3, 'Synthetic Duplicate Alpha', 'DSE-260095-01', '01799998888', 'dup@example.invalid', 'Physical'], // Duplicate ID
                [4, 'Synthetic Bad Phone', 'DSE-260095-04', '12345', 'bad@example.invalid', 'Physical'], // Invalid phone
                ['Total Student=2'], // Footer row should be skipped cleanly
            ],
        ],
    ]);

    $tmpPath = sys_get_temp_dir().'/anonymized-roster-fixture.xlsx';
    file_put_contents($tmpPath, $xlsxBytes);

    $file = new UploadedFile(
        $tmpPath,
        'anonymized-roster-fixture.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true,
    );

    $this->actingAs($academic);

    // 1. Dry-run preview must NOT insert database rows
    $previewResponse = $this->postJson(route('roster-imports.preview'), ['file' => $file]);
    $previewResponse->assertOk();

    $previewData = $previewResponse->json();
    expect($previewData['valid_count'])->toBe(2)
        ->and($previewData['error_count'])->toBe(2)
        ->and($previewData['warning_count'])->toBeGreaterThanOrEqual(2)
        ->and($previewData['rows'][0]['student_code'])->toBe('DSE-260095-01')
        ->and($previewData['rows'][0]['name'])->toBe('Synthetic Student Alpha')
        ->and($previewData['rows'][0]['phone'])->toBe('01711112222')
        ->and($previewData['rows'][1]['phone'])->toBe('01811223344')
        ->and($previewData['rows'][1]['email'])->toBeNull()
        ->and($previewData['rows'][1]['notes'])->toContain('Online Evening')
        ->and(Student::query()->where('student_code', 'DSE-260095-01')->exists())->toBeFalse();

    // 2. Commit inserts valid rows and normalizes phone
    $commitFile = new UploadedFile(
        $tmpPath,
        'anonymized-roster-fixture.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true,
    );

    $commitResponse = $this->postJson(route('roster-imports.commit'), ['file' => $commitFile]);
    $commitResponse->assertOk()
        ->assertJsonPath('created_students', 2)
        ->assertJsonPath('upserted_enrollments', 2)
        ->assertJsonPath('skipped_errors', 2);

    $alpha = Student::query()->where('student_code', 'DSE-260095-01')->firstOrFail();
    expect($alpha->phone)->toBe('01711112222')
        ->and(Enrollment::query()->where('student_id', $alpha->id)->exists())->toBeTrue();

    @unlink($tmpPath);
});

test('non-authorized roles cannot import rosters', function () {
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $this->actingAs($teacher);

    $csv = UploadedFile::fake()->createWithContent('roster.csv', "Student ID,Name,Phone\nDSE-260095-01,Test,01711111111\n");

    $this->post(route('roster-imports.preview'), ['file' => $csv])->assertForbidden();
});
