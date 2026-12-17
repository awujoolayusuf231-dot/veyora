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

        // Domestic manual deliveries are not priced by a fixed state table.
        // The assigned logistics partner or driver confirms the actual route fee.
        return [
            'fee'=>0.00,
            'method'=>'Delivery fee to be confirmed by assigned delivery partner',
            'estimate'=>'Your delivery partner will confirm the exact fee for your destination before dispatch. No fixed minimum is applied and no unconfirmed delivery fee is added to checkout.',
            'payment'=>'after_confirmation',
            'delivery_fee_confirmation_required'=>true,
        ];
    }
}
