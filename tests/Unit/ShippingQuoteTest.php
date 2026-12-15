<?php

namespace Tests\Unit;

use App\Services\ShippingQuote;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ShippingQuoteTest extends TestCase
{
    public function test_ibadan_delivery_is_a_single_receiver_paid_fee(): void
    {
        $quote = (new ShippingQuote())->manualOrderFee([
            'shipping_country_code' => 'NG',
            'shipping_city' => 'Ibadan',
            'shipping_state' => 'Oyo State',
        ]);

        $this->assertSame(2500.0, $quote['fee']);
        $this->assertSame('pay_on_delivery', $quote['payment']);
    }

    public function test_other_oyo_state_delivery_is_five_thousand_naira(): void
    {
        $quote = (new ShippingQuote())->manualOrderFee([
            'shipping_country_code' => 'NG',
            'shipping_city' => 'Ogbomoso',
            'shipping_state' => 'Oyo',
        ]);

        $this->assertSame(5000.0, $quote['fee']);
        $this->assertSame('pay_on_delivery', $quote['payment']);
    }

    public function test_other_nigerian_locations_require_a_seller_quote(): void
    {
        $this->expectException(RuntimeException::class);

        (new ShippingQuote())->manualOrderFee([
            'shipping_country_code' => 'NG',
            'shipping_city' => 'Lagos',
            'shipping_state' => 'Lagos',
        ]);
    }

    public function test_seller_quote_is_used_for_other_nigerian_locations(): void
    {
        $quote = (new ShippingQuote())->manualOrderFee([
            'shipping_country_code' => 'NG',
            'shipping_city' => 'Lagos',
            'shipping_state' => 'Lagos',
        ], 4200);

        $this->assertSame(4200.0, $quote['fee']);
        $this->assertSame('pay_on_delivery', $quote['payment']);
    }

    public function test_international_manual_products_require_a_seller_quote(): void
    {
        $this->expectException(RuntimeException::class);

        (new ShippingQuote())->manualOrderFee([
            'shipping_country_code' => 'GB',
            'shipping_city' => 'London',
            'shipping_state' => '',
        ]);
    }
}
