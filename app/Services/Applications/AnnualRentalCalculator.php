<?php

namespace App\Services\Applications;

/**
 * Computes annual rental from land area, market/zonal value, and total improvement value.
 *
 * Formula:
 * - Land appraisal value = land area x market/zonal value x 3%
 * - Improvement appraisal value = total improvement value x 1%
 * - Annual rental = land appraisal value + improvement appraisal value
 */
final class AnnualRentalCalculator
{
    /**
     * @return array{land_appraisal: string, improvement_appraisal: string, annual_rental: string}|null
     */
    public function breakdown(?string $landArea, ?string $marketZonalValue, ?string $improvementValue): ?array
    {
        $area = $this->normalize($landArea);
        $market = $this->normalize($marketZonalValue);
        $improvement = $this->normalize($improvementValue);

        if ($area === null || $market === null || $improvement === null) {
            return null;
        }

        $landAppraisal = $this->roundMoney(bcmul(bcmul($area, $market, 6), '0.03', 6));
        $improvementAppraisal = $this->roundMoney(bcmul($improvement, '0.01', 6));
        $annualRental = $this->roundMoney(bcadd($landAppraisal, $improvementAppraisal, 6));

        return [
            'land_appraisal' => $landAppraisal,
            'improvement_appraisal' => $improvementAppraisal,
            'annual_rental' => $annualRental,
        ];
    }

    public function compute(?string $landArea, ?string $marketZonalValue, ?string $improvementValue): ?string
    {
        return $this->breakdown($landArea, $marketZonalValue, $improvementValue)['annual_rental'] ?? null;
    }

    /**
     * @return numeric-string|null
     */
    private function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || ! is_numeric($trimmed)) {
            return null;
        }

        if (bccomp($trimmed, '0', 6) === -1) {
            return null;
        }

        return $this->toNumericString($trimmed);
    }

    /**
     * @return numeric-string
     */
    private function toNumericString(string $value): string
    {
        $number = sprintf('%.6F', (float) $value);
        $number = rtrim(rtrim($number, '0'), '.');

        if ($number === '' || $number === '-0' || ! is_numeric($number)) {
            return '0';
        }

        return $number;
    }

    /**
     * @param  numeric-string  $value
     * @return numeric-string
     */
    private function roundMoney(string $value): string
    {
        $rounded = round((float) $value, 2);

        /** @var numeric-string $formatted */
        $formatted = number_format($rounded, 2, '.', '');

        return $formatted;
    }
}
