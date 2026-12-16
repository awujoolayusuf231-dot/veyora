<?php

namespace Tests\Unit;

use App\Services\CheckoutOrderMatcher;
use PHPUnit\Framework\TestCase;

class CheckoutOrderMatcherTest extends TestCase
{
    private function order(): array
    {
        return [
            'status'=>'pending',
            'payment_status'=>'pending',
            'shipping_name'=>'Ada Buyer',
            'shipping_phone'=>'+234 801-234-5678',
            'shipping_address'=>'12 Ring Road',
            'shipping_city'=>'Ibadan',
            'shipping_state'=>'Oyo State',
            'shipping_country'=>'Nigeria',
            'shipping_country_code'=>'NG',
            'shipping_postal_code'=>'200001',
        ];
    }

    private function destination(): array
    {
        return [
            'shipping_name'=>'Ada Buyer',
            'shipping_phone'=>'+2348012345678',
            'shipping_address'=>'12 Ring Road',
            'shipping_city'=>'Ibadan',
            'shipping_state'=>'Oyo State',
            'shipping_country'=>'Nigeria',
            'shipping_country_code'=>'ng',
            'shipping_postal_code'=>'200001',
        ];
    }

    public function test_same_pending_cart_and_destination_reuses_existing_order(): void
    {
        $matcher = new CheckoutOrderMatcher();
        $saved = [['product_id'=>'product-1','supplier_variant_id'=>'variant-a','quantity'=>2]];
        $cart = [['id'=>'product-1','supplier_variant_id'=>'variant-a','quantity'=>2]];
        $this->assertTrue($matcher->matches($this->order(), $saved, $cart, $this->destination()));
    }

    public function test_different_delivery_destination_does_not_reuse_pending_order(): void
    {
        $matcher = new CheckoutOrderMatcher();
        $destination = $this->destination();
        $destination['shipping_city'] = 'Lagos';
        $this->assertFalse($matcher->matches($this->order(), [['product_id'=>'product-1','quantity'=>1]], [['id'=>'product-1','quantity'=>1]], $destination));
    }

    public function test_different_product_or_quantity_does_not_reuse_pending_order(): void
    {
        $matcher = new CheckoutOrderMatcher();
        $this->assertFalse($matcher->matches($this->order(), [['product_id'=>'product-1','quantity'=>1]], [['id'=>'product-1','quantity'=>2]], $this->destination()));
    }

    public function test_paid_order_is_not_reused_for_a_new_purchase(): void
    {
        $matcher = new CheckoutOrderMatcher();
        $order = $this->order();
        $order['payment_status'] = 'paid';
        $this->assertFalse($matcher->matches($order, [['product_id'=>'product-1','quantity'=>1]], [['id'=>'product-1','quantity'=>1]], $this->destination()));
    }
}
