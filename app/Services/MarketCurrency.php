<?php

namespace App\Services;

use InvalidArgumentException;

class MarketCurrency
{
    public function __construct(private readonly array $markets)
    {
    }

    public function country(string $countryCode): array
    {
        $code = strtoupper(trim($countryCode));
        $country = $this->markets['countries'][$code] ?? null;

        if (!is_array($country) || !($country['enabled'] ?? false)) {
            throw new InvalidArgumentException('This Veyora shopping market is not currently available.');
        }

        return ['code' => $code] + $country;
    }

    public function currency(string $currencyCode): array
    {
        $code = strtoupper(trim($currencyCode));
        $currency = $this->markets['currencies'][$code] ?? null;

        if (!is_array($currency)) {
            throw new InvalidArgumentException('This currency is not supported for marketplace display.');
        }

        return ['code' => $code] + $currency;
    }

    /**
     * Convert a display amount using rates expressed as units per USD.
     * The source product price is never modified; this returns a display value.
     *
     * @param array<string, float|int> $usdRates
     */
    public function convertForDisplay(
        float|int $amount,
        string $fromCurrency,
        string $toCurrency,
        array $usdRates
    ): float {
        $from = $this->currency($fromCurrency)['code'];
        $to = $this->currency($toCurrency)['code'];

        if ($from === $to) {
            return round((float) $amount, $this->minorUnits($to));
        }

        $fromRate = $from === 'USD' ? 1.0 : (float) ($usdRates[$from] ?? 0);
        $toRate = $to === 'USD' ? 1.0 : (float) ($usdRates[$to] ?? 0);

        if ($fromRate <= 0 || $toRate <= 0) {
            throw new InvalidArgumentException('A reliable exchange rate is not available for this currency pair.');
        }

        $usdAmount = (float) $amount / $fromRate;

        return round($usdAmount * $toRate, $this->minorUnits($to));
    }

    public function minorUnits(string $currencyCode): int
    {
        return (int) ($this->currency($currencyCode)['minor_units'] ?? 2);
    }

    public function defaultCountry(): array
    {
        return $this->country((string) ($this->markets['default_country'] ?? 'NG'));
    }

    public function defaultCurrency(): array
    {
        return $this->currency((string) ($this->markets['default_currency'] ?? 'NGN'));
    }
}
