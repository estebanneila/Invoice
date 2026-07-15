<?php

namespace Crater\Services;

use Crater\Models\Invoice;
use Crater\Models\VerifactuRecord;
use Illuminate\Support\Facades\DB;

/**
 * VerifactuService
 *
 * Phase 1 (local traceability only): computes a per-company chained SHA-256
 * fingerprint for an invoice, linking it to the previous invoice's fingerprint.
 * Does not sign records with a digital certificate nor submit them to the
 * AEAT — that is explicitly out of scope for this phase.
 *
 * Note: the company has no dedicated NIF/tax-id field yet, so `unique_hash`
 * is used as the stable per-company issuer identifier in the fingerprint.
 * Replace with the real NIF once that field exists, before this is used for
 * anything beyond internal traceability.
 *
 * @package Crater\Services;
 */
class VerifactuService
{
    public function generateRecordFor(Invoice $invoice): VerifactuRecord
    {
        return DB::transaction(function () use ($invoice) {
            $previous = VerifactuRecord::whereCompany($invoice->company_id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $previousHash = $previous->hash ?? null;

            $payload = $this->buildPayload($invoice, $previousHash);

            return VerifactuRecord::create([
                'invoice_id' => $invoice->id,
                'company_id' => $invoice->company_id,
                'hash' => $this->computeHash($payload),
                'previous_hash' => $previousHash,
                'payload' => $payload,
                'generated_at' => now(),
            ]);
        });
    }

    private function buildPayload(Invoice $invoice, ?string $previousHash): array
    {
        $company = $invoice->company;

        return [
            'issuer_id' => $company->unique_hash,
            'issuer_name' => $company->name,
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => optional($invoice->invoice_date)->format('Y-m-d'),
            'invoice_type' => 'F1',
            'total_tax' => (string) $invoice->tax,
            'total_amount' => (string) $invoice->total,
            'previous_hash' => $previousHash,
        ];
    }

    private function computeHash(array $payload): string
    {
        $fingerprintSource = implode('|', [
            $payload['issuer_id'],
            $payload['invoice_number'],
            $payload['invoice_date'],
            $payload['invoice_type'],
            $payload['total_tax'],
            $payload['total_amount'],
            $payload['previous_hash'] ?? '',
        ]);

        return strtoupper(hash('sha256', $fingerprintSource));
    }
}
