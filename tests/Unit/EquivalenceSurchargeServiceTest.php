<?php

use Crater\Models\Company;
use Crater\Models\TaxType;
use Crater\Services\EquivalenceSurchargeService;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
});

test('resolves the mapped surcharge percent for a known IVA rate', function () {
    $service = new EquivalenceSurchargeService();

    expect($service->surchargePercentFor(21))->toBe(5.2);
    expect($service->surchargePercentFor(10))->toBe(1.4);
    expect($service->surchargePercentFor(4))->toBe(0.5);
    expect($service->surchargePercentFor(0))->toBe(0.0);
});

test('returns null for an IVA rate with no mapped surcharge', function () {
    $service = new EquivalenceSurchargeService();

    expect($service->surchargePercentFor(7))->toBeNull();
});

test('creates the company tax type for the surcharge on first use', function () {
    $company = Company::factory()->create();
    $service = new EquivalenceSurchargeService();

    $taxType = $service->resolveSurchargeTaxType($company, 21);

    expect($taxType)->not->toBeNull();
    expect((float) $taxType->percent)->toBe(5.2);
    expect($taxType->company_id)->toBe($company->id);

    $this->assertDatabaseHas('tax_types', [
        'id' => $taxType->id,
        'company_id' => $company->id,
        'percent' => 5.2,
    ]);
});

test('reuses the existing company tax type for the surcharge instead of duplicating it', function () {
    $company = Company::factory()->create();
    $service = new EquivalenceSurchargeService();

    $first = $service->resolveSurchargeTaxType($company, 21);
    $second = $service->resolveSurchargeTaxType($company, 21);

    expect($second->id)->toBe($first->id);
    expect(TaxType::where('company_id', $company->id)->count())->toBe(1);
});

test('does not create a tax type for an unmapped IVA rate', function () {
    $company = Company::factory()->create();
    $service = new EquivalenceSurchargeService();

    $taxType = $service->resolveSurchargeTaxType($company, 7);

    expect($taxType)->toBeNull();
});
