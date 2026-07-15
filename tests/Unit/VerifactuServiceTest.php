<?php

use Crater\Models\Company;
use Crater\Models\Invoice;
use Crater\Models\VerifactuRecord;
use Crater\Services\VerifactuService;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
});

test('first invoice of a company has no previous hash', function () {
    $company = Company::factory()->create(['unique_hash' => 'company-a']);
    $invoice = Invoice::factory()->create(['company_id' => $company->id]);

    $service = new VerifactuService();
    $record = $service->generateRecordFor($invoice);

    expect($record->previous_hash)->toBeNull();
    expect($record->hash)->not->toBeEmpty();
});

test('chains the second invoice hash to the first for the same company', function () {
    $company = Company::factory()->create(['unique_hash' => 'company-a']);
    $invoice1 = Invoice::factory()->create(['company_id' => $company->id]);
    $invoice2 = Invoice::factory()->create(['company_id' => $company->id]);

    $service = new VerifactuService();
    $record1 = $service->generateRecordFor($invoice1);
    $record2 = $service->generateRecordFor($invoice2);

    expect($record2->previous_hash)->toBe($record1->hash);
});

test('keeps independent chains per company', function () {
    $companyA = Company::factory()->create(['unique_hash' => 'company-a']);
    $companyB = Company::factory()->create(['unique_hash' => 'company-b']);

    $invoiceA = Invoice::factory()->create(['company_id' => $companyA->id]);
    $invoiceB = Invoice::factory()->create(['company_id' => $companyB->id]);

    $service = new VerifactuService();
    $recordA = $service->generateRecordFor($invoiceA);
    $recordB = $service->generateRecordFor($invoiceB);

    expect($recordA->previous_hash)->toBeNull();
    expect($recordB->previous_hash)->toBeNull();
    expect($recordA->hash)->not->toBe($recordB->hash);
});
