<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CurrencyRates
{
    public function usdToNgn(): float
    {
        $rate = Cache::remember('veyora.fx.usd_ngn', now()->addHours(6), function () {
            $response = Http::acceptJson()->timeout(12)->get('https://open.er-api.com/v6/latest/USD');
            if (!$response->successful()) {
                throw new RuntimeException('Live USD/NGN exchange rate is temporarily unavailable. Try again later.');
            }
            $rate = (float) ($response->json('rates.NGN') ?? 0);
            if ($rate <= 0) {
                throw new RuntimeException('The currency provider did not return a valid NGN exchange rate.');
            }
            return $rate;
        });
        return (float) $rate;
    }
}
