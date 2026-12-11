<?php

namespace App\Services;

use DomainException;

/**
 * Builds the GRN lines of an "invoice totals" supplier (Unilever). Each line arrives as the invoice prints it:
 * units, net value (already after the supplier's trade discount and FMR) and sales tax. The invoice's FMR,
 * withholding tax and other charges arrive once, for the whole invoice, and are split across the lines here,
 * to the paisa, so the lines always add up to exactly the totals that were entered.
 *
 * FMR is already taken off the net value by the supplier, so it is added back to the line's value and booked
 * as FMR income, as on every other supplier: the payable stays the invoice's net payable and the stock is
 * carried at its cost before FMR. Withholding tax and other charges are on the supplier's invoice, so they
 * are in the payable and in the stock's cost.
 */
class GrnInvoiceTotalsService
{
    /** How far the lines may miss the invoice's net payable before the GRN is refused (rupees). */
    public const NET_PAYABLE_TOLERANCE = 1.0;

    /**
     * The FMR for an invoice amount at a rate (%), to the paisa.
     */
    public static function fmrFor(float $invoiceAmount, float $ratePercent): float
    {
        return round($invoiceAmount * $ratePercent / 100, 2);
    }

    /**
     * Splits a total across weights to the paisa: each share is rounded down, then the paisas left over go to
     * the shares that lost the most in rounding. The shares always add up to the total exactly.
     *
     * @param  list<float>  $weights
     * @return list<float>
     */
    public static function allocate(float $total, array $weights): array
    {
        $count = count($weights);
        $cents = (int) round($total * 100);
        $weightSum = array_sum(array_map(fn ($weight) => max(0.0, (float) $weight), $weights));

        if ($count === 0) {
            return [];
        }

        if ($cents === 0 || $weightSum <= 0) {
            return array_fill(0, $count, 0.0);
        }

        $raw = [];
        $floored = [];

        foreach ($weights as $index => $weight) {
            $raw[$index] = $cents * max(0.0, (float) $weight) / $weightSum;
            $floored[$index] = (int) floor($raw[$index] + 1e-9);
        }

        $left = $cents - array_sum($floored);
        $order = array_keys($raw);
        usort($order, fn ($a, $b) => ($raw[$b] - $floored[$b]) <=> ($raw[$a] - $floored[$a]) ?: $a <=> $b);

        foreach (array_slice($order, 0, $left) as $index) {
            $floored[$index]++;
        }

        return array_map(fn ($share) => $share / 100, array_values($floored));
    }

    /**
     * Builds the full GRN lines from the invoice lines and the invoice's charges.
     *
     * @param  list<array<string, mixed>>  $lines  Each with units, net_value, sales_tax_value and uom_conversion_factor;
     *                                             any other key (product, selling price, batch …) is kept.
     * @param  array{fmr_amount?: float|int|string|null, withholding_tax?: float|int|string|null, other_charges?: float|int|string|null, net_payable: float|int|string}  $charges
     * @return list<array<string, mixed>>
     *
     * @throws DomainException When there are no lines, or the lines miss the invoice's net payable.
     */
    public function buildLines(array $lines, array $charges): array
    {
        $lines = array_values($lines);

        if ($lines === []) {
            throw new DomainException('Add at least one line.');
        }

        $fmr = round((float) ($charges['fmr_amount'] ?? 0), 2);
        $withholdingTax = round((float) ($charges['withholding_tax'] ?? 0), 2);
        $otherCharges = round((float) ($charges['other_charges'] ?? 0), 2);
        $netPayable = round((float) $charges['net_payable'], 2);

        $netValues = array_map(fn ($line) => round((float) ($line['net_value'] ?? 0), 2), $lines);
        $salesTaxes = array_map(fn ($line) => round((float) ($line['sales_tax_value'] ?? 0), 2), $lines);
        $withTax = array_map(fn ($net, $tax) => $net + $tax, $netValues, $salesTaxes);

        $linesTotal = round(array_sum($netValues) + array_sum($salesTaxes) + $withholdingTax + $otherCharges, 2);

        if (abs($linesTotal - $netPayable) > self::NET_PAYABLE_TOLERANCE) {
            throw new DomainException(sprintf(
                'The lines do not match the invoice: net value %s + sales tax %s + withholding tax %s + other charges %s = %s, but the invoice\'s net payable is %s (a difference of %s). Recheck the lines and the totals.',
                number_format(array_sum($netValues), 2),
                number_format(array_sum($salesTaxes), 2),
                number_format($withholdingTax, 2),
                number_format($otherCharges, 2),
                number_format($linesTotal, 2),
                number_format($netPayable, 2),
                number_format(abs($linesTotal - $netPayable), 2),
            ));
        }

        $fmrShares = self::allocate($fmr, $netValues);
        $withholdingShares = self::allocate($withholdingTax, $withTax);
        $otherShares = self::allocate($otherCharges, $withTax);

        $built = [];

        foreach ($lines as $index => $line) {
            $units = round((float) ($line['units'] ?? 0), 2);
            $factor = (float) ($line['uom_conversion_factor'] ?? 1) ?: 1.0;
            $cases = $units / $factor;
            $net = $netValues[$index];
            $lineFmr = $fmrShares[$index];
            $extendedValue = round($net + $lineFmr, 2);
            $payable = round($net + $salesTaxes[$index] + $otherShares[$index] + $withholdingShares[$index], 2);

            $built[] = array_merge($line, [
                'units' => $units,
                'net_value' => $net,
                'uom_conversion_factor' => $factor,
                'qty_in_purchase_uom' => round($cases, 2),
                'qty_in_stock_uom' => $units,
                'quantity_received' => $units,
                'quantity_accepted' => $units,
                'quantity_rejected' => 0,
                'unit_price_per_case' => $cases > 0 ? round($extendedValue / $cases, 6) : null,
                'extended_value' => $extendedValue,
                'discount_value' => 0,
                'fmr_allowance' => $lineFmr,
                'discounted_value_before_tax' => $net,
                'excise_duty' => 0,
                'sales_tax_value' => $salesTaxes[$index],
                'advance_income_tax' => 0,
                'other_charges' => $otherShares[$index],
                'withholding_tax' => $withholdingShares[$index],
                'total_value_with_taxes' => $payable,
                // As on every supplier: the stock costs its value with taxes before FMR (FMR is income).
                'unit_cost' => $units > 0 ? round(($payable + $lineFmr) / $units, 6) : 0,
            ]);
        }

        return $built;
    }
}
