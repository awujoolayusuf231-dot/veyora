<?php

namespace App\Services;

use App\Services\Payments\PaymentGatewayInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Paystack implements PaymentGatewayInterface
{
    private function secret(): string
    {
        $secret = (string) config('paystack.secret_key');
        if ($secret === '') throw new RuntimeException('Paystack is not configured. Add PAYSTACK_SECRET_KEY to your server environment.');
        return $secret;
    }

    public function initialize(string $email, int $amountKobo, string $reference, array $metadata = []): array
    {
        $response = Http::withToken($this->secret())->acceptJson()->asJson()->timeout(25)->post('https://api.paystack.co/transaction/initialize', [
            'email'=>$email, 'amount'=>$amountKobo, 'currency'=>'NGN', 'reference'=>$reference,
            'callback_url'=>route('payments.paystack.callback'), 'metadata'=>$metadata,
        ]);
        if ($response->failed() || !$response->json('status') || !$response->json('data.authorization_url')) throw new RuntimeException($response->json('message') ?? 'Paystack could not start this payment.');
        return $response->json('data');
    }

    public function verify(string $reference): array
    {
        $response = Http::withToken($this->secret())->acceptJson()->timeout(25)->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference));
        if ($response->failed() || !$response->json('status')) throw new RuntimeException($response->json('message') ?? 'Paystack could not verify this payment.');
        return $response->json('data') ?? [];
    }

    public function validWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if (!$signature || !config('paystack.secret_key')) return false;
        return hash_equals(hash_hmac('sha512', $rawBody, config('paystack.secret_key')), $signature);
    }
}
