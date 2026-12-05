<?php

namespace Database\Seeders;

use App\Enums\BatchStatus;
use App\Enums\ProgramCredentialType;
use App\Models\Batch;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\Track;
use Illuminate\Database\Seeder;

class AcademicCatalogSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $programs = [
            [
                'code' => 'DSE',
                'name' => 'Diploma in Software Engineering',
                'credential_type' => ProgramCredentialType::Diploma,
                'duration_months' => 12,
                'has_tracks' => true,
            ],
            [
                'code' => 'DWEC',
                'name' => 'Diploma in Web & E-Commerce',
                'credential_type' => ProgramCredentialType::Diploma,
                'duration_months' => 12,
                'has_tracks' => false,
            ],
            [
                'code' => 'CWEC',
                'name' => 'Certificate in Web & E-Commerce',
                'credential_type' => ProgramCredentialType::Certificate,
                'duration_months' => 6,
                'has_tracks' => false,
            ],
            [
                'code' => 'PGDDS',
                'name' => 'Post Graduate Diploma in Data Science',
                'credential_type' => ProgramCredentialType::Pgd,
                'duration_months' => 12,
                'has_tracks' => false,
            ],
        ];

        foreach ($programs as $programData) {
            Program::query()->updateOrCreate(
                ['code' => $programData['code']],
                [
                    'name' => $programData['name'],
                    'credential_type' => $programData['credential_type'],
                    'duration_months' => $programData['duration_months'],
                    'has_tracks' => $programData['has_tracks'],
                    'is_active' => true,
                ],
            );
        }

        $dse = Program::query()->where('code', 'DSE')->firstOrFail();

        Track::query()->updateOrCreate(
            ['program_id' => $dse->id, 'code' => 'J'],
            ['name' => 'Java & Android Track', 'is_active' => true],
        );

        Track::query()->updateOrCreate(
            ['program_id' => $dse->id, 'code' => 'W'],
            ['name' => 'Web Engineering Track', 'is_active' => true],
        );

        $semesters = [
            ['code' => 'SEM-1', 'name' => '1st Semester', 'sequence_order' => 1],
            ['code' => 'SEM-2', 'name' => '2nd Semester', 'sequence_order' => 2],
            ['code' => 'SEM-3', 'name' => '3rd Semester', 'sequence_order' => 3],
        ];

        foreach ($semesters as $semesterData) {
            Semester::query()->updateOrCreate(
                ['code' => $semesterData['code']],
                [
                    'name' => $semesterData['name'],
                    'sequence_order' => $semesterData['sequence_order'],
                    'is_active' => true,
                ],
            );
        }

        $subjects = [
            ['code' => 'JS101', 'name' => 'JavaScript', 'short_name' => 'JS', 'is_project' => false, 'default_credit_hours' => 3.0],
            ['code' => 'ORA201', 'name' => 'Oracle Database', 'short_name' => 'Oracle', 'is_project' => false, 'default_credit_hours' => 3.0],
            ['code' => 'AND202', 'name' => 'Android Apps', 'short_name' => 'Android', 'is_project' => false, 'default_credit_hours' => 3.0],
            ['code' => 'NODE201', 'name' => 'Node JS', 'short_name' => 'Node JS', 'is_project' => false, 'default_credit_hours' => 3.0],
            ['code' => 'REACT101', 'name' => 'REACT', 'short_name' => 'REACT', 'is_project' => false, 'default_credit_hours' => 3.0],
            ['code' => 'BOOT101', 'name' => 'Bootstrap', 'short_name' => 'Bootstrap', 'is_project' => false, 'default_credit_hours' => 2.0],
            ['code' => 'PROJ299', 'name' => 'Capstone Project', 'short_name' => 'Project', 'is_project' => true, 'default_credit_hours' => 4.0],
        ];

        foreach ($subjects as $subjectData) {
            Subject::query()->updateOrCreate(
                ['code' => $subjectData['code']],
                [
                    'name' => $subjectData['name'],
                    'short_name' => $subjectData['short_name'],
                    'is_project' => $subjectData['is_project'],
                    'default_credit_hours' => $subjectData['default_credit_hours'],
                    'is_active' => true,
                ],
            );
        }

        $batches = [
            [
                'batch_number' => 88,
                'label' => 'Batch 88',
                'intake_year' => 2025,
                'intake_month' => 7,
                'started_on' => '2025-07-01',
                'status' => BatchStatus::Ongoing,
            ],
            [
                'batch_number' => 91,
                'label' => 'Batch 91',
                'intake_year' => 2026,
                'intake_month' => 1,
                'started_on' => '2026-01-10',
                'status' => BatchStatus::Ongoing,
            ],
        ];

        foreach ($batches as $batchData) {
            Batch::query()->updateOrCreate(
                ['batch_number' => $batchData['batch_number']],
                $batchData,
            );
        }
    }
}
