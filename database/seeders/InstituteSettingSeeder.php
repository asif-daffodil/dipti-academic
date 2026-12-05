<?php

namespace Database\Seeders;

use App\Models\InstituteSetting;
use Illuminate\Database\Seeder;

class InstituteSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (InstituteSetting::query()->exists()) {
            return;
        }

        InstituteSetting::query()->create([
            'institute_name' => 'Daffodil International Professional Training Institute (DIPTI)',
            'address' => 'Dhaka, Bangladesh',
            'logo_path' => null,
            'signatories' => [
                [
                    'name' => 'Course Coordinator',
                    'title' => 'Course Coordinator',
                    'signature_path' => null,
                    'order' => 1,
                ],
                [
                    'name' => 'Deputy Academic Director',
                    'title' => 'Deputy Academic Director',
                    'signature_path' => null,
                    'order' => 2,
                ],
                [
                    'name' => 'Executive Director',
                    'title' => 'Executive Director',
                    'signature_path' => null,
                    'order' => 3,
                ],
            ],
            'certificate_eligibility' => config('academic.certificates.eligibility'),
            'attendance_settings' => config('academic.attendance'),
            'followup_settings' => [
                ...config('academic.reports'),
                ...config('academic.followup'),
            ],
            'activity_settings' => config('academic.activities'),
        ]);
    }
}
