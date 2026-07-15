<?php

use Crater\Http\Controllers\V1\Admin\Company\CompaniesController;
use Crater\Http\Requests\CompaniesRequest;
use Crater\Models\Company;
use Crater\Models\CompanySetting;
use Crater\Models\Currency;
use Crater\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->withHeaders([
        'company' => $user->companies()->first()->id,
    ]);
    Sanctum::actingAs(
        $user,
        ['*']
    );
});

test('store user using a form request', function () {
    $this->assertActionUsesFormRequest(
        CompaniesController::class,
        'store',
        CompaniesRequest::class
    );
});

test('store company', function () {
    $company = Company::factory()->raw([
        'currency' => 12,
        'address' => [
            'country_id' => 12
        ]
    ]);

    postJson('/api/v1/companies', $company)
        ->assertStatus(201);

    $company = collect($company)
        ->only([
            'name'
        ])
        ->toArray();

    $this->assertDatabaseHas('companies', $company);
});

test('new company defaults to EUR currency when none is provided', function () {
    $company = Company::factory()->raw([
        'address' => [
            'country_id' => 12
        ]
    ]);
    unset($company['currency']);

    $response = postJson('/api/v1/companies', $company)
        ->assertStatus(201);

    $newCompanyId = $response->json('data.id') ?? Company::where('name', $company['name'])->value('id');

    $eurId = Currency::whereCode('EUR')->value('id');

    expect((int) CompanySetting::getSetting('currency', $newCompanyId))->toBe($eurId);
});

test('new company still respects an explicit currency', function () {
    $company = Company::factory()->raw([
        'currency' => 12,
        'address' => [
            'country_id' => 12
        ]
    ]);

    $response = postJson('/api/v1/companies', $company)
        ->assertStatus(201);

    $newCompanyId = $response->json('data.id') ?? Company::where('name', $company['name'])->value('id');

    expect((int) CompanySetting::getSetting('currency', $newCompanyId))->toBe(12);
});

test('delete company', function () {
    postJson('/api/v1/companies/delete', ["xyz"])
        ->assertStatus(422);
});

test('transfer ownership', function () {
    $company = Company::factory()->create();

    $user = User::factory()->create();

    postJson('/api/v1/transfer/ownership/'.$user->id)
        ->assertOk();
});

test('get companies', function () {
    getJson('/api/v1/companies')
        ->assertOk();
});
