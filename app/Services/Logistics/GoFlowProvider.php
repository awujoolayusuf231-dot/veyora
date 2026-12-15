<?php

namespace App\\Services\\Logistics;

use App\\Contracts\\LogisticsProvider;
use Illuminate\\Support\\Facades\\Http;
use RuntimeException;

class GoFlowProvider implements LogisticsProvider
{
    private const ENDPOINT = 'https://zudjllgouthpgoljklqk.supabase.co/functions/v1/woocommerce-webhook';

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

    /**
     * Submit the documented GoFlow order.created webhook.
     * GoFlow returns its own order_code; Veyora keeps its independent waybill.
     */
    public function createDeliveryNote(array $order, array $parcel): array
    {
        $secret = (string) config('veyora_logistics.providers.goflow.webhook_secret');
        if ($secret === '') {
            throw new RuntimeException('GoFlow webhook secret is not configured.');
        }

        foreach (['id', 'shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city', 'shipping_state'] as $field) {
            if (trim((string) ($order[$field] ?? '')) === '') {
                throw new RuntimeException('GoFlow booking is missing required order field: '.$field);
            }
        }

        $email = trim((string) ($order['customer_email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('A valid customer email is required before sending an order to GoFlow.');
        }

        $payload = [
            'event' => 'order.created',
            'order_id' => (string) $order['id'],
            'customer' => [
                'name' => (string) $order['shipping_name'],
                'phone' => (string) $order['shipping_phone'],
                'email' => $email,
            ],
            'shipping' => [
                'address_1' => (string) $order['shipping_address'],
                'city' => (string) $order['shipping_city'],
                'state' => (string) $order['shipping_state'],
                'country' => strtoupper((string) ($order['shipping_country_code'] ?? 'NG')),
                'shipping_fee' => (float) ($order['delivery_fee_on_arrival'] ?? 0),
            ],
            'notes' => 'Veyora waybill: '.(string) ($order['veyora_waybill_number'] ?? '')
                .' | Product payment is handled by Veyora. Confirm receiver-paid delivery collection directly with GoFlow before dispatch.',
        ];

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            throw new RuntimeException('Could not encode GoFlow delivery order.');
        }

        // GoFlow documents HMAC-SHA256 in X-GoFlow-Signature; the secret is never sent.
        $signature = hash_hmac('sha256', $body, $secret);
        $response = Http::timeout(25)
            ->acceptJson()
            ->withHeaders(['X-GoFlow-Signature' => $signature])
            ->withBody($body, 'application/json')
            ->post(self::ENDPOINT);

        if ($response->failed() || !$response->json('success') || !$response->json('order_code')) {
            throw new RuntimeException('GoFlow did not accept the order (HTTP '.$response->status().').');
        }

        return [
            'provider' => $this->key(),
            'provider_order_code' => (string) $response->json('order_code'),
            'status' => 'submitted',
        ];
    }
}
