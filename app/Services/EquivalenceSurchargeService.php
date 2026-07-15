<?php

namespace Crater\Services;

use Crater\Models\Company;
use Crater\Models\TaxType;

/**
 * EquivalenceSurchargeService
 * @package Crater\Services;
 */
class EquivalenceSurchargeService
{
    /**
     * Returns the surcharge percent mapped to a given IVA percent,
     * or null if that IVA percent has no equivalence surcharge.
     */
    public function surchargePercentFor(float $ivaPercent): ?float
    {
        foreach (config('crater.equivalence_surcharge_rates', []) as $iva => $surcharge) {
            if (abs((float) $iva - $ivaPercent) < 0.001) {
                return (float) $surcharge;
            }
        }

        return null;
    }

    /**
     * Finds (or creates) the company's TaxType for the equivalence surcharge
     * matching the given IVA percent. Returns null if that IVA percent has
     * no mapped surcharge.
     */
    public function resolveSurchargeTaxType(Company $company, float $ivaPercent): ?TaxType
    {
        $surchargePercent = $this->surchargePercentFor($ivaPercent);

        if ($surchargePercent === null) {
            return null;
        }

        $taxType = TaxType::where('company_id', $company->id)
            ->where('type', TaxType::TYPE_GENERAL)
            ->whereBetween('percent', [$surchargePercent - 0.001, $surchargePercent + 0.001])
            ->where('name', $this->surchargeName($surchargePercent))
            ->first();

        if ($taxType) {
            return $taxType;
        }

        return TaxType::create([
            'name' => $this->surchargeName($surchargePercent),
            'percent' => $surchargePercent,
            'compound_tax' => false,
            'collective_tax' => false,
            'company_id' => $company->id,
            'type' => TaxType::TYPE_GENERAL,
        ]);
    }

    private function surchargeName(float $surchargePercent): string
    {
        return 'Recargo de equivalencia '.rtrim(rtrim(number_format($surchargePercent, 2), '0'), '.').'%';
    }
}
