<?php

namespace Tests\Feature;

use App\Services\ShippingQuote;
use Tests\TestCase;

class ShippingQuoteTest extends TestCase
{
    public function test_domestic_manual_delivery_is_always_confirmed_by_assigned_partner_without_fixed_minimum(): void
    {
        $service = app(ShippingQuote::class);
        foreach ([
            ['shipping_country_code'=>'NG','shipping_state'=>'Oyo','shipping_city'=>'Ibadan'],
            ['shipping_country_code'=>'NG','shipping_state'=>'Lagos','shipping_city'=>'Ikeja'],
            ['shipping_country_code'=>'NG','shipping_state'=>'Kano','shipping_city'=>'Kano'],
            ['shipping_country_code'=>'NG','shipping_state'=>'Abia','shipping_city'=>'Umuahia'],
        ] as $destination) {
            $quote = $service->manualOrderFee($destination, 5000);
            $this->assertSame(0.0, $quote['fee']);
            $this->assertTrue($quote['delivery_fee_confirmation_required']);
            $this->assertSame('after_confirmation', $quote['payment']);
            $this->assertStringContainsString('No fixed minimum', $quote['estimate']);
        }
    }

    public function test_international_manual_delivery_keeps_a_seller_quote_when_provided(): void
    {
        $quote = app(ShippingQuote::class)->manualOrderFee([
            'shipping_country_code'=>'GB',
        ], 4200);
        $this->assertSame(4200.0, $quote['fee']);
        $this->assertFalse($quote['delivery_fee_confirmation_required']);
    }
}
