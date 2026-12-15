<?php

namespace App\Services;

use RuntimeException;

class ShippingQuote
{
    /** Return a receiver-paid estimate, not a courier booking or confirmed tariff. */
    public function manualOrderFee(array $destination, float $fallbackFee = 0): array
    {
        $country = strtoupper((string) ($destination['shipping_country_code'] ?? 'NG'));
        if ($country !== 'NG') {
            if ($fallbackFee > 0) {
                return ['fee'=>$fallbackFee,'method'=>'International delivery — pay on arrival','estimate'=>'Seller-provided estimate. Courier availability and final fee must be confirmed before dispatch.','payment'=>'pay_on_delivery'];
            }
            throw new RuntimeException('International delivery needs a seller-set shipping estimate. Please contact the seller before paying for the product.');
        }

        $state = mb_strtolower(trim((string) ($destination['shipping_state'] ?? '')));
        $city = mb_strtolower(trim((string) ($destination['shipping_city'] ?? '')));
        $isOyo = in_array($state, ['oyo', 'oyo state'], true);
        $isIbadan = str_contains($city, 'ibadan') || in_array($city, ['oluyole', 'idu', 'moniya'], true);

        if ($isOyo && $isIbadan) {
            return ['fee'=>2500.00,'method'=>'Veyora delivery — pay on arrival','estimate'=>'Ibadan delivery estimate · Usually 1–3 business days','payment'=>'pay_on_delivery'];
        }
        if ($isOyo) {
            return ['fee'=>5000.00,'method'=>'Veyora delivery — pay on arrival','estimate'=>'Other Oyo State delivery estimate · Usually 2–4 business days','payment'=>'pay_on_delivery'];
        }

        // Domestic delivery outside Oyo must never be quoted below ₦5,000.
        $fee = max(5000.00, $fallbackFee);
        return ['fee'=>$fee,'method'=>'Nationwide logistics — pay on arrival','estimate'=>'Estimated domestic delivery outside Oyo State. Minimum fee ₦5,000; final courier fee must be confirmed before dispatch.','payment'=>'pay_on_delivery'];
    }
}
