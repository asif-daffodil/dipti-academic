<?php

use App\Models\AssessmentScheme;
use Database\Seeders\AssessmentSchemeSeeder;

it('seeds legacy-2019 variants and 2026 schemes idempotently', function () {
    $this->seed(AssessmentSchemeSeeder::class);
    $this->seed(AssessmentSchemeSeeder::class);

    $codes = AssessmentScheme::query()->active()->pluck('code')->all();

    expect($codes)->toContain(
        'legacy-2019',
        'legacy-2019-bootstrap-25-75',
        'legacy-2019-java-android',
        'legacy-2019-project',
        '2026-component',
        '2026-mid-term',
    )->and(AssessmentScheme::query()->count())->toBe(6);

    $legacy = AssessmentScheme::query()->where('code', 'legacy-2019')->firstOrFail();
    expect($legacy->version)->toBe(1)
        ->and($legacy->variant('bootstrap-25-75')->definition['groups']['cw']['weight'])->toBe(25)
        ->and($legacy->variant('java-android')->definition['pass_rules']['min_per_group']['cw'])->toBe(15);

    $factoryScheme = AssessmentScheme::factory()->create();
    expect($factoryScheme->exists)->toBeTrue();
});
