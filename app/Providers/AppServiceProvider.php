<?php

namespace App\Providers;

use App\Services\Paystack;
use App\Services\Payments\PaymentGatewayInterface;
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

    public function boot(): void {}
}
