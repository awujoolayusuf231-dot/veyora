<?php

namespace App\Providers;

use App\Services\Paystack;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\MarketCurrency;
use App\Services\ExchangeRateProvider;
use Illuminate\Support\Facades\View;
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

        View::composer('*', function ($view) {
            $request = request();
            $marketViewData = $request->attributes->get('veyora.market.view_data');

            if (!is_array($marketViewData)) {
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

                // Load rates only if this rendered view actually displays a product price.
                // Keep the result on this request so product grids make at most one provider call.
                $rates = null;
                $loadRates = function () use (&$rates): array {
                    if ($rates !== null) {
                        return $rates;
                    }

                    try {
                        $rates = app(ExchangeRateProvider::class)->usdRates();
                    } catch (\RuntimeException $exception) {
                        // The store remains usable; prices fall back to their source currency.
                        $rates = [];
                    }

                    return $rates;
                };

                $targetCurrency = $currency['code'];
                $targetSymbol = $currency['symbol'];
                $marketViewData = [
                    'veyoraMarketCountry' => $country,
                    'veyoraMarketCurrency' => $currency,
                    'veyoraMarketCountries' => collect(config('market.countries'))
                        ->filter(fn ($market) => $market['enabled'] ?? false)
                        ->all(),
                    'veyoraDisplayPrice' => function (float|int $amount, string $sourceCurrency) use ($loadRates, $targetCurrency, $targetSymbol, $marketService): array {
                        try {
                            $rates = strtoupper($sourceCurrency) === $targetCurrency ? [] : $loadRates();
                            $value = $marketService->convertForDisplay($amount, $sourceCurrency, $targetCurrency, $rates);
                            return [
                                'amount' => $value,
                                'currency' => $targetCurrency,
                                'symbol' => $targetSymbol,
                                'converted' => strtoupper($sourceCurrency) !== $targetCurrency,
                            ];
                        } catch (\InvalidArgumentException $exception) {
                            $source = strtoupper($sourceCurrency);
                            return ['amount' => (float) $amount, 'currency' => $source, 'symbol' => $source.' ', 'converted' => false];
                        }
                    },
                ];

                $request->attributes->set('veyora.market.view_data', $marketViewData);
            }

            $view->with($marketViewData);
        });
    }
}
