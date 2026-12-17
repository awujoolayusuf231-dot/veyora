<?php

namespace Tests\Feature;

use Tests\TestCase;

class CustomerCartControlsTest extends TestCase
{
    public function test_customer_can_remove_one_cart_item_and_checkout_data_is_invalidated(): void
    {
        $this->from('/cart')->withSession([
            'cart' => [
                'product-a' => ['name' => 'A', 'quantity' => 1, 'available_stock' => 5],
                'product-b' => ['name' => 'B', 'quantity' => 2, 'available_stock' => 5],
            ],
            'checkout.shipping_quote' => ['checkout_token' => 'old-token'],
            'checkout.shipping_details' => ['shipping_city' => 'Lagos'],
            'checkout.checkout_token' => 'old-token',
        ])->patch('/cart', [
            'items' => ['product-a' => 1, 'product-b' => 2],
            'remove_item' => 'product-a',
        ])->assertRedirect('/cart')
            ->assertSessionMissing('checkout.shipping_quote')
            ->assertSessionMissing('checkout.shipping_details')
            ->assertSessionMissing('checkout.checkout_token')
            ->assertSessionHas('cart.product-b')
            ->assertSessionMissing('cart.product-a');
    }

    public function test_customer_can_clear_the_entire_cart_and_checkout_session(): void
    {
        $this->withSession([
            'cart' => ['product-a' => ['name' => 'A', 'quantity' => 1]],
            'checkout.shipping_quote' => ['checkout_token' => 'old-token'],
            'checkout.shipping_details' => ['shipping_city' => 'Lagos'],
            'checkout.checkout_token' => 'old-token',
        ])->post('/cart/clear')
            ->assertRedirect('/cart')
            ->assertSessionMissing('cart')
            ->assertSessionMissing('checkout.shipping_quote')
            ->assertSessionMissing('checkout.shipping_details')
            ->assertSessionMissing('checkout.checkout_token');
    }
}
