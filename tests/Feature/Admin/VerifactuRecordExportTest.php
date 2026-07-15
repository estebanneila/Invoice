<?php

use Crater\Models\Company;
use Crater\Models\Invoice;
use Crater\Models\User;
use Crater\Services\VerifactuService;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->companyId = $user->companies()->first()->id;
    $this->withHeaders([
        'company' => $this->companyId,
    ]);
    Sanctum::actingAs(
        $user,
        ['*']
    );
});

test('exports the company verifactu record chain in order', function () {
    $service = new VerifactuService();

    $invoice1 = Invoice::factory()->create(['company_id' => $this->companyId]);
    $invoice2 = Invoice::factory()->create(['company_id' => $this->companyId]);

    $record1 = $service->generateRecordFor($invoice1);
    $record2 = $service->generateRecordFor($invoice2);

    $response = getJson('api/v1/verifactu-records/export')
        ->assertOk();

    $data = $response->json('data');

    expect($data)->toHaveCount(2);
    expect($data[0]['hash'])->toBe($record1->hash);
    expect($data[1]['previous_hash'])->toBe($record1->hash);
    expect($data[1]['hash'])->toBe($record2->hash);
});

test('does not include another company\'s verifactu records', function () {
    $service = new VerifactuService();

    $otherCompany = Company::factory()->create();
    $otherCompanyInvoice = Invoice::factory()->create(['company_id' => $otherCompany->id]);

    $service->generateRecordFor($otherCompanyInvoice);

    $response = getJson('api/v1/verifactu-records/export')
        ->assertOk();

    expect($response->json('data'))->toHaveCount(0);
});
