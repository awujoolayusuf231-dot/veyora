<?php

namespace Tests\Unit;

use App\Services\ShippingQuote;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ShippingQuoteTest extends TestCase
{
    public function test_ibadan_delivery_is_confirmed_by_assigned_partner_without_fixed_fee(): void
    {
        $quote = (new ShippingQuote())->manualOrderFee(['shipping_country_code'=>'NG','shipping_city'=>'Ibadan','shipping_state'=>'Oyo State']);
        $this->assertSame(0.0, $quote['fee']);
        $this->assertSame('after_confirmation', $quote['payment']);
        $this->assertTrue($quote['delivery_fee_confirmation_required']);
    }

    public function test_other_oyo_state_locations_require_logistics_confirmation_without_flat_fee(): void
    {
        $quote = (new ShippingQuote())->manualOrderFee(['shipping_country_code'=>'NG','shipping_city'=>'Ogbomoso','shipping_state'=>'Oyo']);
        $this->assertSame(0.0, $quote['fee']);
        $this->assertSame('after_confirmation', $quote['payment']);
        $this->assertTrue($quote['delivery_fee_confirmation_required']);
    }

    public function test_domestic_delivery_outside_oyo_requires_logistics_confirmation_without_flat_five_thousand_fee(): void
    {
        $quote = (new ShippingQuote())->manualOrderFee(['shipping_country_code'=>'NG','shipping_city'=>'Lagos','shipping_state'=>'Lagos']);
        $this->assertSame(0.0, $quote['fee']);
        $this->assertTrue($quote['delivery_fee_confirmation_required']);
    }

    public function test_old_product_shipping_fee_is_not_applied_as_a_flat_domestic_delivery_fee(): void
    {
        $quote = (new ShippingQuote())->manualOrderFee(['shipping_country_code'=>'NG','shipping_city'=>'Abuja','shipping_state'=>'FCT'], 7500);
        $this->assertSame(0.0, $quote['fee']);
        $this->assertTrue($quote['delivery_fee_confirmation_required']);
    }

    public function test_international_manual_products_can_keep_a_seller_provided_estimate(): void
    {
        $quote = (new ShippingQuote())->manualOrderFee(['shipping_country_code'=>'GB','shipping_city'=>'London','shipping_state'=>''], 7500);
        $this->assertSame(7500.0, $quote['fee']);
        $this->assertSame('pay_on_delivery', $quote['payment']);
    }

    public function test_international_manual_products_require_a_seller_quote(): void
    {
        $this->expectException(RuntimeException::class);
        (new ShippingQuote())->manualOrderFee(['shipping_country_code'=>'GB','shipping_city'=>'London','shipping_state'=>'']);
    }
}
