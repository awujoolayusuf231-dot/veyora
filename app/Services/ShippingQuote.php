<?php

namespace App\Services;

use RuntimeException;

class ShippingQuote
{
    /**
     * Return one receiver-paid delivery estimate for all manual products in a cart.
     * This is not a courier booking or a confirmed third-party tariff.
     */
    public function manualOrderFee(array $destination, float $fallbackFee = 0): array
    {
        $country = strtoupper((string) ($destination['shipping_country_code'] ?? 'NG'));

        if ($country !== 'NG') {
            if ($fallbackFee > 0) {
                return [
                    'fee' => $fallbackFee,
                    'method' => 'International delivery — pay on arrival',
                    'estimate' => 'Seller-provided estimate. Courier availability and final fee must be confirmed before dispatch.',
                    'payment' => 'pay_on_delivery',
                ];
            }

            throw new RuntimeException('International delivery needs a seller-set shipping estimate. Please contact the seller before paying for the product.');
        }

        $state = mb_strtolower(trim((string) ($destination['shipping_state'] ?? '')));
        $city = mb_strtolower(trim((string) ($destination['shipping_city'] ?? '')));
        $isOyo = in_array($state, ['oyo', 'oyo state'], true);
        $isIbadan = str_contains($city, 'ibadan')
            || in_array($city, ['oluyole', 'idu', 'moniya'], true);

        if ($isOyo && $isIbadan) {
            return [
                'fee' => 2500.00,
                'method' => 'Veyora delivery — pay on arrival',
                'estimate' => 'Ibadan delivery estimate · Usually 1–3 business days',
                'payment' => 'pay_on_delivery',
            ];
        }

        if ($isOyo) {
            return [
                'fee' => 5000.00,
                'method' => 'Veyora delivery — pay on arrival',
                'estimate' => 'Other Oyo State delivery estimate · Usually 2–4 business days',
                'payment' => 'pay_on_delivery',
            ];
        }

        if ($fallbackFee > 0) {
            return [
                'fee' => $fallbackFee,
                'method' => 'Nationwide logistics — pay on arrival',
                'estimate' => 'Seller-provided delivery estimate. Courier availability and final fee must be confirmed before dispatch.',
                'payment' => 'pay_on_delivery',
            ];
        }

        throw new RuntimeException('Delivery to this location needs a confirmed logistics quote. Please contact Veyora support before paying for the product.');
    }
}
