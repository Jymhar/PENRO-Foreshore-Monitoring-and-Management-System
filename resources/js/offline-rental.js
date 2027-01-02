/**
 * Client-side port of App\Services\Applications\AnnualRentalCalculator.
 *
 * Land appraisal = (area x market/zonal value, scale 6) x 3%
 * Improvement appraisal = improvement value x 1%
 * Annual rental = land appraisal + improvement appraisal
 *
 * Bit-for-bit parity with PHP is achieved by:
 * 1. Normalizing inputs with exact IEEE-754 binary -> decimal `%.6F` formatting
 *    (matching PHP `sprintf('%.6F', (float) $value)`).
 * 2. Performing BCMath scale-6 multiplications in exact BigInt micro-units.
 * 3. Rounding money with an exact port of PHP's `_php_math_round` (HALF_UP)
 *    followed by `%.2F` formatting of the resulting binary64 value.
 */
function copysign(magnitude, sign) {
    return sign < 0 || Object.is(sign, -0) ? -Math.abs(magnitude) : Math.abs(magnitude);
}

function decomposeDouble(value) {
    const buffer = new ArrayBuffer(8);
    const view = new DataView(buffer);
    view.setFloat64(0, Math.abs(value), false);
    const hi = view.getUint32(0, false);
    const lo = view.getUint32(4, false);
    const expBits = (hi >>> 20) & 0x7ff;
    const frac = (BigInt(hi & 0xfffff) << 32n) | BigInt(lo >>> 0);
    const mantissa = expBits === 0 ? frac : (1n << 52n) | frac;
    const exp2 = (expBits === 0 ? -1022 : expBits - 1023) - 52;
    return { mantissa, exp2 };
}

/**
 * Exact C `sprintf('%.<decimals>F', value)` (ties-to-even on exact binary value).
 */
function formatBinaryFixed(value, decimals) {
    if (!Number.isFinite(value)) {
        return '0';
    }
    const negative = value < 0 || Object.is(value, -0);
    const { mantissa, exp2 } = decomposeDouble(value);
    const scale = 10n ** BigInt(decimals);
    // value * 10^decimals = mantissa * 5^decimals * 2^(exp2 + decimals)
    const num = mantissa * (5n ** BigInt(decimals));
    const twoExp = exp2 + decimals;
    let scaled;
    if (twoExp >= 0) {
        scaled = num << BigInt(twoExp);
    } else {
        const den = 1n << BigInt(-twoExp);
        const q = num / den;
        const r = num % den;
        scaled = r * 2n > den || (r * 2n === den && (q & 1n) === 1n) ? q + 1n : q;
    }
    const text = scaled.toString().padStart(decimals + 1, '0');
    const whole = decimals > 0 ? text.slice(0, -decimals) : text;
    const frac = decimals > 0 ? text.slice(-decimals) : '';
    return `${negative && scaled !== 0n ? '-' : ''}${whole}${decimals > 0 ? `.${frac}` : ''}`;
}

/**
 * Port of PHP `_php_math_round($value, 2, PHP_ROUND_HALF_UP)`.
 */
function phpRound2(value) {
    if (!Number.isFinite(value) || value === 0) {
        return value;
    }

    const exponent = 100;
    let tmpValue = value >= 0 ? Math.floor(value * exponent) : Math.ceil(value * exponent);
    const tmpValue2 = value >= 0 ? tmpValue + 1.0 : tmpValue - 1.0;

    if (tmpValue2 / exponent === value) {
        tmpValue = tmpValue2;
    }

    if (Math.abs(tmpValue) >= 1e16) {
        return value;
    }

    const edgeCase = Math.abs((tmpValue + copysign(0.5, tmpValue)) / exponent);
    tmpValue = Math.abs(value) >= edgeCase
        ? tmpValue + copysign(1.0, tmpValue)
        : tmpValue;

    return tmpValue / exponent;
}

/**
 * Port of AnnualRentalCalculator::roundMoney (`number_format(round((float)$v, 2), 2, '.', '')`).
 */
function roundMoneyFromDecimal(decimalString) {
    const rounded = phpRound2(phpRound2(Number(decimalString)));
    return formatBinaryFixed(rounded, 2);
}

function roundMoneyString(microBigInt) {
    return roundMoneyFromDecimal(microToDecimalString(microBigInt));
}

function centsToDecimalString(cents) {
    const negative = cents < 0n;
    const abs = negative ? -cents : cents;
    return `${negative ? '-' : ''}${abs / 100n}.${String(abs % 100n).padStart(2, '0')}`;
}

function decimalMoneyToCents(value) {
    const [whole, frac] = value.split('.');
    return BigInt(whole) * 100n + BigInt(frac);
}

function microToDecimalString(micro) {
    const negative = micro < 0n;
    const abs = negative ? -micro : micro;
    const whole = abs / 1_000_000n;
    const frac = String(abs % 1_000_000n).padStart(6, '0');
    return `${negative ? '-' : ''}${whole}.${frac}`;
}

/**
 * Mirrors normalize() + toNumericString(): non-numeric or negative (at scale 6) -> null.
 * Returns exact micro-units (value * 1e6) as BigInt, or null.
 */
function toMicroUnits(value) {
    if (value === null || value === undefined) {
        return null;
    }

    const trimmed = String(value).trim();
    if (trimmed === '' || !/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/.test(trimmed)) {
        return null;
    }

    // Reject scientific notation like PHP 8.5 bccomp() does; guard float range.
    const numeric = Number(trimmed);
    if (!Number.isFinite(numeric) || numeric >= 1e21) {
        return null;
    }

    // bccomp($trimmed, '0', 6) < 0 means strictly below -0.0000005 after scale-6 truncation.
    if (numeric < -0.000001) {
        return null;
    }

    const fixed6 = formatBinaryFixed(numeric, 6);
    if (fixed6.startsWith('-')) {
        return 0n; // Values between -0.0000005 and 0 normalize to '0' via rtrim('-0.000000').
    }

    const [whole, fraction = ''] = fixed6.split('.');
    return BigInt(whole) * 1_000_000n + BigInt(fraction.padEnd(6, '0').slice(0, 6));
}

export function rentalBreakdown(landArea, marketZonalValue, improvementValue) {
    const areaMicro = toMicroUnits(landArea);
    const marketMicro = toMicroUnits(marketZonalValue);
    const improvementMicro = toMicroUnits(improvementValue);

    if (areaMicro === null || marketMicro === null || improvementMicro === null) {
        return null;
    }

    // bcmul(bcmul(area, market, 6), '0.03', 6) and bcmul(improvement, '0.01', 6)
    const areaTimesMarketMicro = (areaMicro * marketMicro) / 1_000_000n;
    const landMicro6 = (areaTimesMarketMicro * 3n) / 100n;
    const improvementMicro6 = improvementMicro / 100n;

    const landAppraisal = roundMoneyString(landMicro6);
    const improvementAppraisal = roundMoneyString(improvementMicro6);
    const sumCents = decimalMoneyToCents(landAppraisal) + decimalMoneyToCents(improvementAppraisal);
    // PHP runs bcadd() on the two 2-decimal strings then roundMoney() again on the sum string.
    const annualRental = roundMoneyFromDecimal(centsToDecimalString(sumCents));

    return {
        land_appraisal: landAppraisal,
        improvement_appraisal: improvementAppraisal,
        annual_rental: annualRental,
    };
}

export function computeRental(landArea, marketZonalValue, improvementValue) {
    return rentalBreakdown(landArea, marketZonalValue, improvementValue)?.annual_rental ?? null;
}
