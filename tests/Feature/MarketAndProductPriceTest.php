<?php

namespace Tests\Feature;

use App\Services\ExchangeRateProvider;
use App\Services\SupabaseData;
use Mockery;
use Tests\TestCase;

class MarketAndProductPriceTest extends TestCase
{
    public function test_selected_market_is_persisted_in_session_and_used_on_the_next_request(): void
    {
        $this->from('/cart')
            ->post('/market', ['country' => 'gb'])
            ->assertRedirect('/cart')
            ->assertSessionHas('veyora.market.country', 'GB')
            ->assertSessionHas('veyora.market.currency', 'GBP');

        $provider = Mockery::mock(ExchangeRateProvider::class);
        $provider->shouldNotReceive('usdRates');
        $this->app->instance(ExchangeRateProvider::class, $provider);

        $this->get('/cart')
            ->assertOk()
            ->assertSessionHas('veyora.market.country', 'GB')
            ->assertSee('United Kingdom (GBP)');
    }

    public function test_unsupported_markets_are_rejected_without_changing_the_session(): void
    {
        $this->withSession([
            'veyora.market.country' => 'NG',
            'veyora.market.currency' => 'NGN',
        ])->from('/cart')
            ->post('/market', ['country' => 'ZZ'])
            ->assertRedirect('/cart')
            ->assertSessionHasErrors('market')
            ->assertSessionHas('veyora.market.country', 'NG')
            ->assertSessionHas('veyora.market.currency', 'NGN');
    }

    public function test_product_cards_show_approximate_prices_and_load_rates_once_per_page(): void
    {
        $products = [
            $this->product('first-product', 150000),
            $this->product('second-product', 75000),
        ];
        $this->bindProductCatalog($products);
        $this->mockRates();

        $this->withSession([
            'veyora.market.country' => 'GB',
            'veyora.market.currency' => 'GBP',
        ])->get('/products')
            ->assertOk()
            ->assertSee('£80.00')
            ->assertSee('£40.00')
            ->assertSee('Approximate display price');
    }

    public function test_product_detail_shows_an_approximate_display_price(): void
    {
        $product = $this->product('detail-product', 150000);
        $database = Mockery::mock(SupabaseData::class);
        $database->shouldReceive('select')
            ->once()
            ->with('products', Mockery::type('array'))
            ->andReturn([$product]);
        $this->app->instance(SupabaseData::class, $database);
        $this->mockRates();

        $this->withSession([
            'veyora.market.country' => 'GB',
            'veyora.market.currency' => 'GBP',
        ])->get('/products/detail-product')
            ->assertOk()
            ->assertSee('£80.00')
            ->assertSee('Approximate display price only.')
            ->assertSee('Paystack payments remain NGN-only.');
    }

    private function bindProductCatalog(array $products): void
    {
        $database = Mockery::mock(SupabaseData::class);
        $database->shouldReceive('select')
            ->once()
            ->with('products', Mockery::type('array'))
            ->andReturn($products);
        $database->shouldReceive('select')
            ->once()
            ->with('categories', Mockery::type('array'))
            ->andReturn([]);

        $this->app->instance(SupabaseData::class, $database);
    }

    private function mockRates(): void
    {
        $provider = Mockery::mock(ExchangeRateProvider::class);
        $provider->shouldReceive('usdRates')
            ->once()
            ->andReturn([
                'USD' => 1.0,
                'NGN' => 1500.0,
                'GBP' => 0.8,
                'EUR' => 0.92,
                'CAD' => 1.4,
                'AUD' => 1.5,
            ]);

        $this->app->instance(ExchangeRateProvider::class, $provider);
    }

    private function product(string $slug, int $price): array
    {
        return [
            'id' => $slug,
            'slug' => $slug,
            'name' => ucfirst($slug),
            'price' => $price,
            'currency' => 'NGN',
            'stock_quantity' => 5,
            'origin_country' => 'Nigeria',
            'image_url' => null,
            'gallery_images' => [],
            'description' => 'Product description',
        ];
    }
}
