<?php

namespace App\Services\Payments;

interface PaymentGatewayInterface
{
    public function initialize(string $email, int $amountMinor, string $reference, array $metadata = []): array;
    public function verify(string $reference): array;
    public function validWebhookSignature(string $rawBody, ?string $signature): bool;
}
