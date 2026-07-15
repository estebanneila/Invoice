<?php

namespace Crater\Http\Controllers\V1\Admin\Settings;

use Crater\Http\Controllers\Controller;
use Crater\Http\Resources\TaxTypeResource;
use Crater\Models\Company;
use Crater\Models\TaxType;
use Crater\Services\EquivalenceSurchargeService;
use Illuminate\Http\Request;

class ResolveEquivalenceSurchargeTaxTypeController extends Controller
{
    /**
     * Finds (or creates) the company's equivalence surcharge TaxType
     * matching the given IVA percent.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function __invoke(Request $request, EquivalenceSurchargeService $service)
    {
        $this->authorize('create', TaxType::class);

        $request->validate([
            'iva_percent' => ['required', 'numeric'],
        ]);

        $company = Company::find($request->header('company'));

        $taxType = $service->resolveSurchargeTaxType($company, (float) $request->iva_percent);

        if (!$taxType) {
            return response()->json(['tax_type' => null]);
        }

        return response()->json([
            'tax_type' => new TaxTypeResource($taxType),
        ]);
    }
}
