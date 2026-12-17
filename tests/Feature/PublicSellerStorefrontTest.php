<?php

namespace Tests\\Feature;

use App\\Services\\SupabaseData;
use Mockery;
use Tests\\TestCase;

class PublicSellerStorefrontTest extends TestCase
{
    public function test_public_storefront_shows_only_the_sellers_active_products_and_verified_reviews(): void
    {
        $sellerId = '33333333-3333-4333-8333-333333333333';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->with('supplier_profiles', [
            'select'=>'id,business_name,country,supplier_type,verification_status',
            'id'=>'eq.'.$sellerId,
            'limit'=>1,
        ])->andReturn([[
            'id'=>$sellerId,
            'business_name'=>'Test Seller Store',
            'country'=>'Nigeria',
            'supplier_type'=>'local',
            'verification_status'=>'approved',
        ]]);
        $db->shouldReceive('adminSelect')->once()->with('products', Mockery::on(fn (array $query) =>
            ($query['supplier_id'] ?? null) === 'eq.'.$sellerId
            && ($query['status'] ?? null) === 'eq.active'
        ))->andReturn([[
            'id'=>'product-1',
            'name'=>'Test Product',
            'slug'=>'test-product',
            'price'=>2500,
            'currency'=>'NGN',
            'image_url'=>null,
            'stock_quantity'=>4,
        ]]);
        $db->shouldReceive('adminSelect')->once()->with('order_reviews', Mockery::on(fn (array $query) =>
            ($query['reviewee_id'] ?? null) === 'eq.'.$sellerId
            && ($query['reviewer_role'] ?? null) === 'eq.buyer'
        ))->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $this->get(route('stores.show', ['supplierId'=>$sellerId, 'slug'=>'test-seller-store']))
            ->assertOk()
            ->assertSee('Test Seller Store')
            ->assertSee('Test Product')
            ->assertSee('Share this store');
    }

    public function test_public_storefront_rejects_non_uuid_seller_identifiers(): void
    {
        $this->get('/stores/not-a-seller')
            ->assertNotFound();
    }
}
