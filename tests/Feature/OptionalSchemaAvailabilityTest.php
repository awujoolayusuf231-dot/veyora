<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\SupabaseApiException;
use App\Services\SupabaseData;
use Mockery;
use Tests\TestCase;

class OptionalSchemaAvailabilityTest extends TestCase
{
    private const SELLER_ID = '22222222-2222-4222-8222-222222222222';

    private const BUYER_ID = '33333333-3333-4333-8333-333333333333';

    private const ORDER_ID = '44444444-4444-4444-8444-444444444444';

    public function test_supplier_dashboard_loads_without_orders_when_reviews_table_is_missing(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('order_items', Mockery::type('array'), 'seller-token')
            ->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('order_reviews', Mockery::type('array'))
            ->andThrow($this->missingTable('order_reviews'));
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->sellerSession())
            ->get(route('supplier.dashboard'));

        $response->assertOk()
            ->assertSee('Make your store')
            ->assertSee('Seller review information is temporarily unavailable because the reviews database table is not ready.')
            ->assertSee('0')
            ->assertDontSee('Could not find the table');
    }

    public function test_supplier_order_page_keeps_existing_orders_when_reviews_table_is_missing(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('order_items', Mockery::type('array'), 'seller-token')
            ->andReturn([[
                'id' => 'item-1',
                'order_id' => self::ORDER_ID,
                'product_name' => 'Test product',
                'quantity' => 1,
                'unit_price' => 1250,
                'line_total' => 1250,
            ]]);
        $db->shouldReceive('select')
            ->once()
            ->with('orders', Mockery::type('array'), 'seller-token')
            ->andReturn([[
                'id' => self::ORDER_ID,
                'order_number' => 'VY-TEST-1',
                'status' => 'delivered',
                'payment_status' => 'paid',
                'currency' => 'NGN',
                'customer_id' => self::BUYER_ID,
                'shipping_name' => 'Buyer',
                'shipping_phone' => '08000000000',
                'shipping_address' => 'Test Road',
                'shipping_city' => 'Ibadan',
                'shipping_state' => 'Oyo',
                'created_at' => now()->toIso8601String(),
            ]]);
        $db->shouldReceive('select')
            ->once()
            ->with('shipments', Mockery::type('array'), 'seller-token')
            ->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('profiles', Mockery::type('array'))
            ->andReturn([['id' => self::BUYER_ID, 'full_name' => 'Buyer']]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('order_reviews', Mockery::type('array'))
            ->andThrow($this->missingTable('order_reviews'));
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->sellerSession())
            ->get(route('supplier.orders'));

        $response->assertOk()
            ->assertSee('VY-TEST-1')
            ->assertSee('Test product')
            ->assertSee('Verified review information is temporarily unavailable because the reviews database table is not ready.')
            ->assertDontSee('Submit buyer review');
    }

    public function test_public_product_page_loads_when_optional_seller_reviews_are_missing(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('products', Mockery::type('array'))
            ->andReturn([[
                'id' => 'product-1',
                'name' => 'Test product',
                'slug' => 'optional-reviews-test-product',
                'description' => 'A product used for a local test.',
                'price' => 1250,
                'currency' => 'NGN',
                'image_url' => null,
                'gallery_images' => [],
                'manual_variants' => [],
                'stock_quantity' => 1,
                'supplier_id' => self::SELLER_ID,
                'source_provider' => 'manual',
            ]]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('order_reviews', Mockery::type('array'))
            ->andThrow($this->missingTable('order_reviews'));
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('supplier_profiles', Mockery::type('array'))
            ->andReturn([['id' => self::SELLER_ID, 'business_name' => 'Test Store']]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->get(route('products.show', 'optional-reviews-test-product'));

        $response->assertOk()
            ->assertSee('Test product')
            ->assertSee('Verified reviews are temporarily unavailable.');
    }

    public function test_buyer_order_page_loads_when_order_reviews_table_is_missing(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('orders', Mockery::type('array'), 'buyer-token')
            ->andReturn([[
                'id' => self::ORDER_ID,
                'order_number' => 'VY-TEST-2',
                'status' => 'processing',
                'payment_status' => 'paid',
                'created_at' => now()->toIso8601String(),
                'subtotal' => 1250,
                'shipping_fee' => 0,
                'total' => 1250,
                'shipping_name' => 'Buyer',
                'shipping_phone' => '08000000000',
                'shipping_address' => 'Test Road',
                'shipping_city' => 'Ibadan',
                'shipping_state' => 'Oyo',
            ]]);
        $db->shouldReceive('select')
            ->once()
            ->with('order_items', Mockery::type('array'), 'buyer-token')
            ->andReturn([]);
        $db->shouldReceive('select')
            ->once()
            ->with('shipments', Mockery::type('array'), 'buyer-token')
            ->andReturn([]);
        $db->shouldReceive('select')
            ->once()
            ->with('cj_fulfillment_orders', Mockery::type('array'), 'buyer-token')
            ->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('order_reviews', Mockery::type('array'))
            ->andThrow($this->missingTable('order_reviews'));
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->buyerSession())
            ->get(route('orders.show', self::ORDER_ID));

        $response->assertOk()
            ->assertSee('VY-TEST-2')
            ->assertSee('Review information is temporarily unavailable.')
            ->assertDontSee('Could not find the table');
    }

    public function test_buyer_order_page_keeps_order_details_when_optional_cj_tracking_table_is_missing(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->with('orders', Mockery::type('array'), 'buyer-token')->andReturn([[
            'id' => self::ORDER_ID,
            'order_number' => 'VY-TEST-3',
            'status' => 'processing',
            'payment_status' => 'paid',
            'created_at' => now()->toIso8601String(),
            'subtotal' => 1250,
            'shipping_fee' => 0,
            'total' => 1250,
            'shipping_name' => 'Buyer',
            'shipping_phone' => '08000000000',
            'shipping_address' => 'Test Road',
            'shipping_city' => 'Ibadan',
            'shipping_state' => 'Oyo',
        ]]);
        $db->shouldReceive('select')->once()->with('order_items', Mockery::type('array'), 'buyer-token')->andReturn([]);
        $db->shouldReceive('select')->once()->with('shipments', Mockery::type('array'), 'buyer-token')->andReturn([]);
        $db->shouldReceive('select')
            ->once()
            ->with('cj_fulfillment_orders', Mockery::type('array'), 'buyer-token')
            ->andThrow($this->missingTable('cj_fulfillment_orders'));
        $db->shouldReceive('adminSelect')->once()->with('order_reviews', Mockery::type('array'))->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->buyerSession())
            ->get(route('orders.show', self::ORDER_ID));

        $response->assertOk()
            ->assertSee('VY-TEST-3')
            ->assertSee('International supplier tracking information is temporarily unavailable.');
    }

    public function test_non_schema_review_errors_are_not_hidden_as_an_empty_review_list(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('order_reviews', Mockery::type('array'))
            ->andThrow(new SupabaseApiException('admin.select', 'order_reviews', 403, '42501', 'permission denied'));
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->sellerSession())
            ->get(route('supplier.dashboard'));

        $response->assertStatus(503)
            ->assertSee('temporarily unavailable')
            ->assertDontSee('Seller review information is temporarily unavailable.');
    }

    private function missingTable(string $table): SupabaseApiException
    {
        return new SupabaseApiException(
            'admin.select',
            $table,
            404,
            'PGRST205',
            "Could not find the table 'public.{$table}' in the schema cache"
        );
    }

    private function sellerSession(): array
    {
        return [
            'supabase' => [
                'access_token' => 'seller-token',
                'user' => ['id' => self::SELLER_ID, 'email' => 'seller@example.test'],
                'profile' => ['role' => 'supplier', 'full_name' => 'Seller'],
            ],
        ];
    }

    private function buyerSession(): array
    {
        return [
            'supabase' => [
                'access_token' => 'buyer-token',
                'user' => ['id' => self::BUYER_ID, 'email' => 'buyer@example.test'],
                'profile' => ['role' => 'customer', 'full_name' => 'Buyer'],
            ],
        ];
    }
}
