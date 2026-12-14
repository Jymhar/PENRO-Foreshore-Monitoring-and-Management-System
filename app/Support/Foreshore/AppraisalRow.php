<?php

namespace App\Support\Foreshore;

/**
 * One appraisal record parsed from a worksheet row.
 */
final class AppraisalRow
{
    /**
     * @param  list<int>  $sourceRows  Every worksheet row that contributed to this record.
     */
    public function __construct(
        public int $year,
        public string $sheet,
        public int $row,
        public string $applicationNumber,
        public ?string $applicationType,
        public ?string $actualUse,
        public ?string $actualOccupant,
        public ?float $totalLandArea,
        public ?string $barangay,
        public ?string $municipality,
        public ?string $cenro,
        public ?string $dateOfApplication,
        public ?string $dateReceivedByPenro,
        public ?string $dateReleasedByPenro,
        public ?string $dateReceivedByRo,
        public ?string $dateApprovedAppraisal,
        public ?string $approvedProvisionalPermit,
        public ?string $provisionalPermitNumber,
        public ?float $annualRental,
        public ?string $remarks,
        public array $sourceRows,
    ) {}

    /**
     * Combine a duplicate row for the same application without overwriting
     * values that are already present.
     */
    public function merge(self $other): self
    {
        return new self(
            year: $this->year,
            sheet: $this->sheet,
            row: min($this->row, $other->row),
            applicationNumber: $this->applicationNumber,
            applicationType: $this->applicationType ?? $other->applicationType,
            actualUse: $this->actualUse ?? $other->actualUse,
            actualOccupant: $this->actualOccupant ?? $other->actualOccupant,
            totalLandArea: $this->totalLandArea ?? $other->totalLandArea,
            barangay: $this->barangay ?? $other->barangay,
            municipality: $this->municipality ?? $other->municipality,
            cenro: $this->cenro ?? $other->cenro,
            dateOfApplication: $this->dateOfApplication ?? $other->dateOfApplication,
            dateReceivedByPenro: $this->dateReceivedByPenro ?? $other->dateReceivedByPenro,
            dateReleasedByPenro: $this->dateReleasedByPenro ?? $other->dateReleasedByPenro,
            dateReceivedByRo: $this->dateReceivedByRo ?? $other->dateReceivedByRo,
            dateApprovedAppraisal: $this->dateApprovedAppraisal ?? $other->dateApprovedAppraisal,
            approvedProvisionalPermit: $this->approvedProvisionalPermit ?? $other->approvedProvisionalPermit,
            provisionalPermitNumber: $this->provisionalPermitNumber ?? $other->provisionalPermitNumber,
            annualRental: $this->annualRental ?? $other->annualRental,
            remarks: $this->mergeRemarks($other->remarks),
            sourceRows: $this->mergeSourceRows($other->sourceRows),
        );
    }

    /**
     * Report columns where both rows have a value but the values disagree.
     *
     * @return list<string>
     */
    public function conflicts(self $other): array
    {
        $fields = [
            'Actual use' => [$this->actualUse, $other->actualUse],
            'Actual occupant' => [$this->actualOccupant, $other->actualOccupant],
            'Total land area' => [$this->totalLandArea, $other->totalLandArea],
            'Barangay' => [$this->barangay, $other->barangay],
            'Municipality' => [$this->municipality, $other->municipality],
            'CENRO' => [$this->cenro, $other->cenro],
            'Date of application' => [$this->dateOfApplication, $other->dateOfApplication],
            'Date received by PENRO' => [$this->dateReceivedByPenro, $other->dateReceivedByPenro],
            'Date released from PENRO' => [$this->dateReleasedByPenro, $other->dateReleasedByPenro],
            'Date received by RO' => [$this->dateReceivedByRo, $other->dateReceivedByRo],
            'Date approved appraisal' => [$this->dateApprovedAppraisal, $other->dateApprovedAppraisal],
            'Approved provisional permit' => [$this->approvedProvisionalPermit, $other->approvedProvisionalPermit],
            'Provisional permit number' => [$this->provisionalPermitNumber, $other->provisionalPermitNumber],
            'Annual rental' => [$this->annualRental, $other->annualRental],
        ];

        $conflicts = [];

        foreach ($fields as $label => [$left, $right]) {
            if ($left === null || $right === null) {
                continue;
            }

            if (is_float($left) && is_float($right)) {
                if (round($left, 2) !== round($right, 2)) {
                    $conflicts[] = $label;
                }

                continue;
            }

            if (mb_strtolower((string) $left) !== mb_strtolower((string) $right)) {
                $conflicts[] = $label;
            }
        }

        return $conflicts;
    }

    private function mergeRemarks(?string $other): ?string
    {
        if ($other === null) {
            return $this->remarks;
        }

        if ($this->remarks === null) {
            return $other;
        }

        if (mb_strtolower($this->remarks) === mb_strtolower($other)) {
            return $this->remarks;
        }

        return $this->remarks.' | '.$other;
    }

    /**
     * @param  list<int>  $other
     * @return list<int>
     */
    private function mergeSourceRows(array $other): array
    {
        $rows = array_values(array_unique([...$this->sourceRows, ...$other]));

        sort($rows);

        return $rows;
    }
}
