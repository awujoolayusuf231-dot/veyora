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
                return [
                    'fee'=>$fallbackFee,
                    'method'=>'International delivery — pay on arrival',
                    'estimate'=>'Seller-provided estimate. Courier availability and final fee must be confirmed before dispatch.',
                    'payment'=>'pay_on_delivery',
                    'delivery_fee_confirmation_required'=>false,
                ];
            }
            throw new RuntimeException('International delivery needs a seller-set shipping estimate. Please contact the seller before paying for the product.');
        }

        $state = mb_strtolower(trim((string) ($destination['shipping_state'] ?? '')));
        $city = mb_strtolower(trim((string) ($destination['shipping_city'] ?? '')));
        $isOyo = in_array($state, ['oyo', 'oyo state'], true);
        $isIbadan = str_contains($city, 'ibadan') || in_array($city, ['oluyole', 'idu', 'moniya'], true);

        if ($isOyo && $isIbadan) {
            return [
                'fee'=>2500.00,
                'method'=>'Ibadan local delivery — pay on arrival',
                'estimate'=>'Ibadan delivery fee: ₦2,500, payable directly to the delivery partner on arrival.',
                'payment'=>'pay_on_delivery',
                'delivery_fee_confirmation_required'=>false,
            ];
        }

        // Ignore legacy product-level flat fees for domestic manual delivery.
        // Veyora confirms the actual courier fee with the customer before dispatch.
        return [
            'fee'=>0.00,
            'method'=>'Delivery fee to be confirmed by Veyora logistics',
            'estimate'=>'Delivery fee will be confirmed by Veyora logistics before dispatch. Our team will call you to agree the cost; no estimated fee is added to your online payment.',
            'payment'=>'after_confirmation',
            'delivery_fee_confirmation_required'=>true,
        ];
    }
}
