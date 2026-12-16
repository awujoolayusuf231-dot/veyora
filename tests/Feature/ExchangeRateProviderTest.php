<?php

namespace Tests\Feature;

use App\Services\ExchangeRateProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ExchangeRateProviderTest extends TestCase
{
    public function test_returns_and_caches_rates_from_a_successful_response(): void
    {
        Http::fake([
            'https://open.er-api.com/v6/latest/USD' => Http::response([
                'result' => 'success',
                'rates' => $this->validRates(),
            ]),
        ]);

        $provider = app(ExchangeRateProvider::class);
        $rates = $provider->usdRates();

        self::assertSame(1500.0, $rates['NGN']);
        self::assertSame(0.8, $rates['GBP']);
        self::assertSame($rates, $provider->usdRates());
        Http::assertSentCount(1);
    }

    public function test_rejects_an_invalid_or_incomplete_provider_response(): void
    {
        Http::fake([
            'https://open.er-api.com/v6/latest/USD' => Http::response([
                'result' => 'success',
                'rates' => ['USD' => 1, 'NGN' => 1500],
            ]),
        ]);

        try {
            app(ExchangeRateProvider::class)->usdRates();
            self::fail('Incomplete provider rates should not be accepted.');
        } catch (RuntimeException $exception) {
            self::assertSame('Currency display is temporarily unavailable. Please try again later.', $exception->getMessage());
        }
    }

    public function test_uses_stale_rates_when_the_provider_is_unavailable(): void
    {
        Cache::put('veyora:fx:usd-rates:stale:v1', $this->validRates(), now()->addDay());
        Http::fake([
            'https://open.er-api.com/v6/latest/USD' => Http::response([], 503),
        ]);

        self::assertSame($this->validRates(), app(ExchangeRateProvider::class)->usdRates());
    }

    public function test_fails_when_the_provider_and_stale_cache_are_unavailable(): void
    {
        Http::fake([
            'https://open.er-api.com/v6/latest/USD' => Http::response([], 503),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Currency display is temporarily unavailable.');

        app(ExchangeRateProvider::class)->usdRates();
    }

    private function validRates(): array
    {
        return [
            'USD' => 1.0,
            'NGN' => 1500.0,
            'GBP' => 0.8,
            'EUR' => 0.92,
            'CAD' => 1.4,
            'AUD' => 1.5,
        ];
    }
}
