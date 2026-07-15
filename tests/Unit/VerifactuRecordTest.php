<?php

use Crater\Models\Company;
use Crater\Models\Invoice;
use Crater\Models\VerifactuRecord;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
});

test('a verifactu record belongs to an invoice and a company', function () {
    $invoice = Invoice::factory()->create();

    $record = VerifactuRecord::create([
        'invoice_id' => $invoice->id,
        'company_id' => $invoice->company_id,
        'hash' => str_repeat('a', 64),
        'previous_hash' => null,
        'payload' => ['foo' => 'bar'],
        'generated_at' => now(),
    ]);

    expect($record->invoice->id)->toBe($invoice->id);
    expect($record->company->id)->toBe($invoice->company_id);
    expect($record->payload)->toBe(['foo' => 'bar']);
});

test('an invoice has one verifactu record', function () {
    $invoice = Invoice::factory()->create();

    expect($invoice->verifactuRecord)->toBeNull();

    VerifactuRecord::create([
        'invoice_id' => $invoice->id,
        'company_id' => $invoice->company_id,
        'hash' => str_repeat('b', 64),
        'previous_hash' => null,
        'payload' => [],
        'generated_at' => now(),
    ]);

    expect($invoice->fresh()->verifactuRecord)->not->toBeNull();
});
