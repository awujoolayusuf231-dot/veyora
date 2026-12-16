<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ExchangeRateProvider
{
    private const CACHE_KEY = 'veyora:fx:usd-rates:v1';
    private const STALE_KEY = 'veyora:fx:usd-rates:stale:v1';

    /**
     * Return rates as units of each currency per one US dollar.
     * Never return a fabricated or silently fixed exchange rate.
     *
     * @return array<string, float>
     */
    public function usdRates(): array
    {
        try {
            $rates = Cache::remember(self::CACHE_KEY, now()->addHours(6), function (): array {
                $response = Http::acceptJson()->connectTimeout(5)->timeout(10)
                    ->get('https://open.er-api.com/v6/latest/USD');

                if (!$response->successful() || $response->json('result') !== 'success') {
                    throw new RuntimeException('The exchange-rate provider is unavailable.');
                }

                $rates = $response->json('rates');
                if (!is_array($rates) || (float) ($rates['USD'] ?? 0) !== 1.0) {
                    throw new RuntimeException('The exchange-rate provider returned invalid data.');
                }

                $clean = [];
                foreach ($rates as $code => $rate) {
                    if (is_string($code) && preg_match('/^[A-Z]{3}$/', $code) && is_numeric($rate) && (float) $rate > 0) {
                        $clean[$code] = (float) $rate;
                    }
                }

                foreach (array_keys(config('market.currencies', [])) as $currencyCode) {
                    if ($currencyCode !== 'USD' && !isset($clean[$currencyCode])) {
                        throw new RuntimeException('The exchange-rate provider returned incomplete currency data.');
                    }
                }

                Cache::put(self::STALE_KEY, $clean, now()->addDays(3));

                return $clean;
            });

            return is_array($rates) ? $rates : [];
        } catch (\Throwable $exception) {
            report($exception);
            $stale = Cache::get(self::STALE_KEY);

            if (is_array($stale) && $stale) {
                return $stale;
            }

            throw new RuntimeException('Currency display is temporarily unavailable. Please try again later.', 0, $exception);
        }
    }
}
