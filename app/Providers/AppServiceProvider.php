<?php

namespace App\Providers;

use App\Services\Paystack;
use App\Services\Payments\PaymentGatewayInterface;\nuse App\Services\MarketCurrency;\nuse App\Services\ExchangeRateProvider;\nuse Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGatewayInterface::class, function ($app) {
            $provider = (string) config('payment.default', 'paystack');

            if ($provider !== 'paystack') {
                throw new RuntimeException('The configured payment provider is not implemented. Paystack is currently the only supported provider.');
            }

            if (!config('payment.providers.paystack.enabled', true)) {
                throw new RuntimeException('Paystack payments are disabled in the server configuration.');
            }

            return $app->make(Paystack::class);
        });
    }

    public function boot(): void
    {
        $this->app->singleton(MarketCurrency::class, fn () => new MarketCurrency(config('market')));

        View::composer('layout', function ($view) {
            $marketService = app(MarketCurrency::class);
            $countryCode = (string) session('veyora.market.country', config('market.default_country', 'NG'));
            try {
                $country = $marketService->country($countryCode);
            } catch (\InvalidArgumentException $exception) {
                $country = $marketService->defaultCountry();
            }

            $currencyCode = (string) session('veyora.market.currency', $country['currency']);
            try {
                $currency = $marketService->currency($currencyCode);
            } catch (\InvalidArgumentException $exception) {
                $currency = $marketService->currency($country['currency']);
            }

            $rates = [];
            try {
                $rates = app(ExchangeRateProvider::class)->usdRates();
            } catch (\RuntimeException $exception) {
                // The store remains usable; prices fall back to their source currency.
            }

            $view->with([
                'veyoraMarketCountry' => $country,
                'veyoraMarketCurrency' => $currency,
                'veyoraMarketCountries' => collect(config('market.countries'))
                    ->filter(fn ($market) => $market['enabled'] ?? false)
                    ->all(),
                'veyoraMarketRatesAvailable' => !empty($rates),
                'veyoraDisplayPrice' => function (float|int $amount, string $sourceCurrency): array {
                    try {
                        $target = (string) session('veyora.market.currency', config('market.default_currency', 'NGN'));
                        $rates = app(ExchangeRateProvider::class)->usdRates();
                        $value = app(MarketCurrency::class)->convertForDisplay($amount, $sourceCurrency, $target, $rates);
                        $currency = app(MarketCurrency::class)->currency($target);
                        return ['amount' => $value, 'currency' => $target, 'symbol' => $currency['symbol'], 'converted' => strtoupper($sourceCurrency) !== $target];
                    } catch (\Throwable $exception) {
                        return ['amount' => (float) $amount, 'currency' => strtoupper($sourceCurrency), 'symbol' => strtoupper($sourceCurrency).' ', 'converted' => false];
                    }
                },
            ]);
        });
    }
}
