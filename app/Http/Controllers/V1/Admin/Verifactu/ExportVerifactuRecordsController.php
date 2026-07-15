<?php

namespace Crater\Http\Controllers\V1\Admin\Verifactu;

use Crater\Http\Controllers\Controller;
use Crater\Http\Resources\VerifactuRecordResource;
use Crater\Models\Company;
use Crater\Models\VerifactuRecord;
use Illuminate\Http\Request;

class ExportVerifactuRecordsController extends Controller
{
    /**
     * Exports the full chained VERI*FACTU record history of the current
     * company, in chain order, for auditing purposes.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function __invoke(Request $request)
    {
        $company = Company::find($request->header('company'));

        $this->authorize('manage company', $company);

        $records = VerifactuRecord::whereCompany($company->id)
            ->with('invoice')
            ->orderBy('id')
            ->get();

        return VerifactuRecordResource::collection($records);
    }
}
