<?php

namespace App\\Services;

use Illuminate\\Support\\Facades\\Http;
use RuntimeException;

class ShippingQuote
{
    /**
     * One manual-catalogue delivery charge per order, never per item/quantity.
     * Outside Oyo, Google Distance Matrix supplies road distance; the configurable
     * Veyora estimate is not represented as a courier's confirmed tariff.
     */
    public function manualOrderFee(array $destination, float $fallbackFee = 0): array
    {
        $country = strtoupper((string) ($destination['shipping_country_code'] ?? 'NG'));
        if ($country !== 'NG') {
            if ($fallbackFee > 0) return ['fee'=>$fallbackFee, 'method'=>'Seller-set International Delivery Estimate', 'estimate'=>'Seller-provided shipping estimate; final courier service is confirmed before dispatch.', 'distance_km'=>null];
            throw new RuntimeException('International delivery for this manual product needs a seller-set shipping estimate. Please contact the seller before payment.');
        }

        $state = mb_strtolower(trim((string) ($destination['shipping_state'] ?? '')));
        $city = mb_strtolower(trim((string) ($destination['shipping_city'] ?? '')));
        $isOyo = in_array($state, ['oyo', 'oyo state'], true);

        if ($isOyo && (str_contains($city, 'ibadan') || in_array($city, ['oluyole','idu','moniya'], true))) {
            return ['fee'=>2500.00, 'method'=>'Veyora Local Delivery — Ibadan', 'estimate'=>'Usually 1–3 business days', 'distance_km'=>null];
        }
        if ($isOyo) {
            return ['fee'=>5000.00, 'method'=>'Veyora Regional Delivery — Oyo State', 'estimate'=>'Usually 2–4 business days', 'distance_km'=>null];
        }

        $key = (string) config('veyora_shipping.google_maps_key');
        if ($key === '') {
            if ($fallbackFee > 0) return ['fee'=>$fallbackFee, 'method'=>'Seller-set Nationwide Delivery Estimate', 'estimate'=>'Seller-provided delivery estimate; confirm courier fee before dispatch.', 'distance_km'=>null];
            throw new RuntimeException('Road-distance pricing is not configured for this destination. Add a Google Maps Distance Matrix key or a seller-set shipping estimate.');
        }

        $origin = (string) config('veyora_shipping.origin', 'Ibadan, Oyo State, Nigeria');
        $destinationText = implode(', ', array_filter([
            $destination['shipping_address'] ?? '',
            $destination['shipping_city'] ?? '',
            $destination['shipping_state'] ?? '',
            $destination['shipping_country'] ?? 'Nigeria',
        ]));
        $response = Http::timeout(15)->get('https://maps.googleapis.com/maps/api/distancematrix/json', [
            'origins'=>$origin,
            'destinations'=>$destinationText,
            'mode'=>'driving',
            'units'=>'metric',
            'key'=>$key,
        ]);
        if ($response->failed() || $response->json('status') !== 'OK' || $response->json('rows.0.elements.0.status') !== 'OK') {
            throw new RuntimeException('We could not verify a road route to this address. Please contact Veyora support for a delivery quote.');
        }

        $meters = (int) $response->json('rows.0.elements.0.distance.value', 0);
        if ($meters < 1) throw new RuntimeException('A valid road distance was not returned for this address.');
        $km = $meters / 1000;
        $base = (float) config('veyora_shipping.base_fee_ngn', 1500);
        $perKm = (float) config('veyora_shipping.per_km_ngn', 100);
        $fee = ceil(($base + ($km * $perKm)) / 100) * 100;

        return [
            'fee'=>$fee,
            'method'=>'Veyora Road-Distance Estimate',
            'estimate'=>'Estimated road distance: '.number_format($km, 1).' km. Final courier charge may be confirmed before dispatch.',
            'distance_km'=>round($km, 1),
        ];
    }
}
