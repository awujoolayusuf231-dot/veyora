<?php

namespace Tests\Unit;

use App\Services\MarketCurrency;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MarketCurrencyTest extends TestCase
{
    private function market(): MarketCurrency
    {
        return new MarketCurrency([
            'default_country' => 'NG',
            'default_currency' => 'NGN',
            'countries' => [
                'NG' => ['name' => 'Nigeria', 'currency' => 'NGN', 'locale' => 'en_NG', 'enabled' => true],
                'GB' => ['name' => 'United Kingdom', 'currency' => 'GBP', 'locale' => 'en_GB', 'enabled' => true],
                'US' => ['name' => 'United States', 'currency' => 'USD', 'locale' => 'en_US', 'enabled' => true],
                'XX' => ['name' => 'Unavailable', 'currency' => 'XXX', 'enabled' => false],
            ],
            'currencies' => [
                'NGN' => ['name' => 'Naira', 'symbol' => '₦', 'minor_units' => 2],
                'GBP' => ['name' => 'Pound', 'symbol' => '£', 'minor_units' => 2],
                'USD' => ['name' => 'Dollar', 'symbol' => '$', 'minor_units' => 2],
            ],
        ]);
    }

    public function test_nigeria_remains_the_default_market_and_currency(): void
    {
        self::assertSame('NG', $this->market()->defaultCountry()['code']);
        self::assertSame('NGN', $this->market()->defaultCurrency()['code']);
    }

    public function test_country_and_currency_codes_are_normalized(): void
    {
        self::assertSame('GB', $this->market()->country('gb')['code']);
        self::assertSame('GBP', $this->market()->currency('gbp')['code']);
    }

    public function test_disabled_or_unknown_markets_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->market()->country('XX');
    }

    public function test_unknown_currencies_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->market()->currency('XXX');
    }

    public function test_display_conversion_uses_usd_based_rates_without_mutating_source_amount(): void
    {
        $service = $this->market();
        $sourceAmount = 100.00;
        $converted = $service->convertForDisplay($sourceAmount, 'USD', 'GBP', ['GBP' => 0.79, 'NGN' => 1500]);

        self::assertSame(79.0, $converted);
        self::assertSame(100.0, $sourceAmount);
    }

    public function test_same_currency_does_not_require_an_exchange_rate(): void
    {
        self::assertSame(1250.5, $this->market()->convertForDisplay(1250.5, 'NGN', 'NGN', []));
    }

    public function test_missing_exchange_rate_fails_closed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->market()->convertForDisplay(100, 'USD', 'GBP', []);
    }
}
