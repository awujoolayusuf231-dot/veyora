<?php

namespace App\Services\Logistics;

use App\Contracts\LogisticsProvider;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoFlowProvider implements LogisticsProvider
{
    public function key(): string { return 'goflow'; }
    public function name(): string { return 'GoFlow'; }

    public function supportsReceiverPaidDelivery(): bool
    {
        return (bool) config('veyora_logistics.providers.goflow.receiver_paid', false);
    }

    public function supports(array $destination, array $parcel): bool
    {
        return strtoupper((string) ($destination['shipping_country_code'] ?? '')) === 'NG'
            && (bool) config('veyora_logistics.providers.goflow.enabled', false);
    }

    /** Submit a courier delivery note; Veyora retains its own waybill number. */
    public function createDeliveryNote(array $order, array $parcel): array
    {
        $url = (string) config('veyora_logistics.providers.goflow.endpoint');
        $secret = (string) config('veyora_logistics.providers.goflow.webhook_secret');
        if (!$url || !$secret) throw new RuntimeException('GoFlow is not fully configured.');

        $payload = [
            'event' => 'order.created',
            'order_id' => (string) ($order['id'] ?? ''),
            'customer' => [
                'name' => (string) ($order['shipping_name'] ?? ''),
                'phone' => (string) ($order['shipping_phone'] ?? ''),
                'email' => (string) ($order['customer_email'] ?? ''),
            ],
            'shipping' => [
                'address_1' => (string) ($order['shipping_address'] ?? ''),
                'city' => (string) ($order['shipping_city'] ?? ''),
                'state' => (string) ($order['shipping_state'] ?? ''),
                'country' => strtoupper((string) ($order['shipping_country_code'] ?? 'NG')),
                'shipping_fee' => (float) ($order['delivery_fee_on_arrival'] ?? 0),
            ],
            'notes' => 'Veyora waybill: '.(string) ($order['veyora_waybill_number'] ?? '')
                .' | Receiver pays delivery fee only to rider on arrival; product is prepaid.'
                .' | Parcel: '.json_encode($parcel),
        ];

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($body === false) throw new RuntimeException('Could not encode GoFlow delivery note.');
        $signature = hash_hmac('sha256', $body, $secret);
        $response = Http::timeout(25)
            ->withHeaders(['X-GoFlow-Signature' => $signature])
            ->withBody($body, 'application/json')
            ->post($url);

        if ($response->failed() || !$response->json('success') || !$response->json('order_code')) {
            throw new RuntimeException('GoFlow did not accept the delivery note: '.($response->json('message') ?? $response->body()));
        }

        return [
            'provider' => $this->key(),
            'provider_order_code' => (string) $response->json('order_code'),
            'status' => 'submitted',
            'response' => $response->json(),
        ];
    }
}
