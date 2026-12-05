<?php

use App\Enums\OfferingAssessmentType;
use App\Enums\UserRole;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\InstituteSettingSeeder;
use Tests\Support\XlsxReader;

beforeEach(function () {
    $this->seed([
        AssessmentSchemeSeeder::class,
        InstituteSettingSeeder::class,
    ]);
});

test('final 8-component tabulation exports valid DOCX, XLSX, and PDF snapshots', function () {
    $teacher = User::factory()->withRole(UserRole::Teacher)->create(['name' => 'Synthetic Instructor One']);
    $batch = Batch::factory()->create(['batch_number' => 88, 'label' => 'Batch 88']);
    $program = Program::factory()->create(['code' => 'DSE']);
    $semester = Semester::factory()->create(['code' => 'SEM-2', 'name' => '2nd Semester', 'sequence_order' => 2]);
    $subject = Subject::factory()->create(['code' => 'NODE201', 'name' => 'Node JS']);
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
    ]);

    $student1 = Student::factory()->create(['student_code' => 'DSE-250088-01', 'name' => 'Synthetic Alpha']);
    $student2 = Student::factory()->create(['student_code' => 'DSE-250088-02', 'name' => 'Synthetic Beta']);

    $enr1 = Enrollment::factory()->create(['student_id' => $student1->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);
    $enr2 = Enrollment::factory()->create(['student_id' => $student2->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);

    AssessmentMark::factory()->create([
        'offering_id' => $offering->id,
        'enrollment_id' => $enr1->id,
        'component_scores' => [
            'attendance' => 7,
            'mid' => 18,
            'viva' => 4,
            'assignment' => 7,
            'presentation' => 8,
            'quiz' => 9,
            'final_exam' => 22,
            'practical' => 13,
        ],
        'total_score' => 88,
        'grade' => 'A',
        'passed' => true,
    ]);

    AssessmentMark::factory()->create([
        'offering_id' => $offering->id,
        'enrollment_id' => $enr2->id,
        'component_scores' => [
            'attendance' => 5,
            'mid' => 'A',
            'viva' => 3,
            'assignment' => 'ANS',
            'presentation' => 6,
            'quiz' => 5,
            'final_exam' => 15,
            'practical' => 10,
        ],
        'total_score' => 44,
        'grade' => 'C',
        'passed' => true,
    ]);

    $this->actingAs($teacher);

    // 1. DOCX snapshot check
    $docxRes = $this->get(route('tabulations.docx', $offering));
    $docxRes->assertOk();
    $docxBinary = $docxRes->getContent();
    expect(is_string($docxBinary))->toBeTrue();

    $docxTmp = sys_get_temp_dir().'/tab-snapshot.docx';
    file_put_contents($docxTmp, (string) $docxBinary);
    $zip = new ZipArchive;
    expect($zip->open($docxTmp))->toBeTrue();
    $docXml = (string) $zip->getFromName('word/document.xml');
    $zip->close();
    @unlink($docxTmp);

    expect($docXml)
        ->toContain('2nd Semester (Final)')
        ->toContain('Batch: 88')
        ->toContain('Subject: Node JS')
        ->toContain('TEACHER NAME: Synthetic Instructor One')
        ->toContain('MARKS ON')
        ->toContain('PASS ON')
        ->toContain('DSE-250088-01')
        ->toContain('Synthetic Alpha')
        ->toContain('ANS')
        ->toContain('Exam Coordinator')
        ->toContain('Course Coordinator');

    // 2. XLSX snapshot check
    $xlsxRes = $this->get(route('tabulations.xlsx', $offering));
    $xlsxRes->assertOk();
    $xlsxTmp = sys_get_temp_dir().'/tab-snapshot.xlsx';
    file_put_contents($xlsxTmp, (string) $xlsxRes->getContent());
    $reader = new XlsxReader($xlsxTmp);
    $rows = $reader->readSheet('Tabulation');
    @unlink($xlsxTmp);

    expect(implode('|', array_map('strval', $rows[7] ?? [])))->toContain('SL NO|STUDENT ID|STUDENT NAME|Attendance')
        ->and((string) ($rows[8]['A'] ?? ''))->toBe('MARKS ON')
        ->and((string) ($rows[9]['A'] ?? ''))->toBe('PASS ON')
        ->and((string) ($rows[10]['B'] ?? ''))->toBe('DSE-250088-01')
        ->and((float) ($rows[10]['L'] ?? 0))->toBe(88.0);

    // 3. PDF snapshot check
    $pdfRes = $this->get(route('tabulations.pdf', $offering));
    $pdfRes->assertOk();
    $pdfContent = (string) $pdfRes->getContent();
    expect($pdfContent)->toStartWith('%PDF-1.')
        ->and($pdfContent)->toContain('Node JS')
        ->and($pdfContent)->toContain('MARKS ON');
});

test('mid-term single component tabulation exports cleanly', function () {
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $batch = Batch::factory()->create(['batch_number' => 91, 'label' => 'Batch 91']);
    $program = Program::factory()->create(['code' => 'DWEC']);
    $semester = Semester::factory()->create(['code' => 'SEM-1', 'name' => '1st Semester', 'sequence_order' => 1]);
    $subject = Subject::factory()->create(['code' => 'REACT101', 'name' => 'REACT']);
    $scheme = AssessmentScheme::query()->where('code', '2026-mid-term')->firstOrFail();

    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::MidTerm,
    ]);

    $student = Student::factory()->create(['student_code' => 'DWEC-260091-01', 'name' => 'Synthetic Mid Learner']);
    $enr = Enrollment::factory()->create(['student_id' => $student->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);

    AssessmentMark::factory()->create([
        'offering_id' => $offering->id,
        'enrollment_id' => $enr->id,
        'component_scores' => ['mid' => 16],
        'total_score' => 16,
        'grade' => 'A',
        'passed' => true,
    ]);

    $this->actingAs($teacher);
    $pdfRes = $this->get(route('tabulations.pdf', $offering));
    $pdfRes->assertOk();
    expect((string) $pdfRes->getContent())
        ->toStartWith('%PDF-1.')
        ->toContain('1st Semester \(Mid\)')
        ->toContain('DWEC-260091-01');
});
