<?php

namespace App\Services;

class OrderTotalsCalculator
{
    /**
     * @param  iterable<array{unit_price: string|int|float, quantity: int}>  $lines
     * @return array{subtotal: string, shipping_fee: string, tax: string, grand_total: string}
     */
    public function calculate(iterable $lines): array
    {
        $subtotalCents = 0;
        $hasItems = false;

        foreach ($lines as $line) {
            $hasItems = true;
            $subtotalCents += (int) round((float) $line['unit_price'] * (int) $line['quantity'] * 100);
        }

        $subtotal = $subtotalCents / 100;
        $freeShippingThreshold = config('shop.free_shipping_threshold');
        $shippingFee = ! $hasItems
            || ($freeShippingThreshold !== null && $subtotal >= (float) $freeShippingThreshold)
            ? 0
            : (float) config('shop.shipping_fee', 0);
        $tax = round($subtotal * (float) config('shop.tax_rate', 0), 2);
        $grandTotal = round($subtotal + $shippingFee + $tax, 2);

        return [
            'subtotal' => number_format($subtotal, 2, '.', ''),
            'shipping_fee' => number_format($shippingFee, 2, '.', ''),
            'tax' => number_format($tax, 2, '.', ''),
            'grand_total' => number_format($grandTotal, 2, '.', ''),
        ];
    }

    public function lineTotal(string|int|float $unitPrice, int $quantity): string
    {
        return number_format(round((float) $unitPrice * $quantity, 2), 2, '.', '');
    }
}
