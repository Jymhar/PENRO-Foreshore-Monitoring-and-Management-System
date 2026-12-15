<?php

use App\Services\Applications\AnnualRentalCalculator;

it('computes annual rental from land area, market zonal value, and total improvement value', function () {
    $calculator = new AnnualRentalCalculator;

    $result = $calculator->breakdown('100', '500', '20000');

    expect($result)->toBe([
        'land_appraisal' => '1500.00',
        'improvement_appraisal' => '200.00',
        'annual_rental' => '1700.00',
    ]);
});

it('returns null when any required input is missing', function () {
    $calculator = new AnnualRentalCalculator;

    expect($calculator->compute('100', '500', null))->toBeNull()
        ->and($calculator->compute('100', null, '20000'))->toBeNull()
        ->and($calculator->compute(null, '500', '20000'))->toBeNull()
        ->and($calculator->compute('', '500', '20000'))->toBeNull();
});

it('returns null for negative or invalid inputs', function () {
    $calculator = new AnnualRentalCalculator;

    expect($calculator->compute('-1', '500', '20000'))->toBeNull()
        ->and($calculator->compute('100', 'abc', '20000'))->toBeNull();
});
