<?php

namespace Crater\Http\Controllers\V1\Admin\Invoice;

use Crater\Http\Controllers\Controller;
use Crater\Jobs\GenerateInvoicePdfJob;
use Crater\Jobs\GenerateVerifactuRecordJob;
use Crater\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;

class ChangeInvoiceStatusController extends Controller
{
    /**
    * Handle the incoming request.
    *
    * @param  \Illuminate\Http\Request  $request
    * @return \Illuminate\Http\JsonResponse
    */
    public function __invoke(Request $request, Invoice $invoice)
    {
        $this->authorize('send invoice', $invoice);

        if ($request->status == Invoice::STATUS_SENT) {
            $invoice->status = Invoice::STATUS_SENT;
            $invoice->sent = true;
            $invoice->save();

            Bus::chain([
                new GenerateVerifactuRecordJob($invoice),
                new GenerateInvoicePdfJob($invoice, true),
            ])->dispatch();
        } elseif ($request->status == Invoice::STATUS_COMPLETED) {
            $invoice->status = Invoice::STATUS_COMPLETED;
            $invoice->paid_status = Invoice::STATUS_PAID;
            $invoice->due_amount = 0;
            $invoice->save();

            Bus::chain([
                new GenerateVerifactuRecordJob($invoice),
                new GenerateInvoicePdfJob($invoice, true),
            ])->dispatch();
        }

        return response()->json([
            'success' => true,
        ]);
    }
}
