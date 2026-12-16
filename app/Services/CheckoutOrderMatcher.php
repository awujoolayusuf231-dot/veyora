<?php

namespace App\Services;

class CheckoutOrderMatcher
{
    /**
     * Match a new checkout against an existing unpaid order for the same
     * customer, products/variants, quantities and delivery destination.
     */
    public function matches(array $order, array $savedItems, array $cart, array $destination): bool
    {
        if (($order['payment_status'] ?? '') !== 'pending' || ($order['status'] ?? '') !== 'pending') {
            return false;
        }

        return $this->itemSignature($savedItems, true) === $this->itemSignature($cart, false)
            && $this->destinationSignature($order, true) === $this->destinationSignature($destination, false);
    }

    private function itemSignature(array $items, bool $fromOrder): string
    {
        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                'product_id'=>(string)($fromOrder ? ($item['product_id'] ?? '') : ($item['product_id'] ?? $item['id'] ?? '')),
                'variant_id'=>(string)($item['supplier_variant_id'] ?? ''),
                'quantity'=>(int)($item['quantity'] ?? 0),
            ];
        }
        usort($rows, fn($a, $b) => [$a['product_id'], $a['variant_id'], $a['quantity']] <=> [$b['product_id'], $b['variant_id'], $b['quantity']]);
        return hash('sha256', json_encode($rows, JSON_UNESCAPED_SLASHES) ?: '[]');
    }

    private function destinationSignature(array $data, bool $fromOrder): string
    {
        $fields = [
            'shipping_name',
            'shipping_phone',
            'shipping_address',
            'shipping_city',
            'shipping_state',
            'shipping_country',
            'shipping_country_code',
            'shipping_postal_code',
        ];
        $normalized = [];
        foreach ($fields as $field) {
            $value = trim((string)($data[$field] ?? ''));
            if ($field === 'shipping_phone') {
                $value = preg_replace('/[^0-9+]/', '', $value) ?? $value;
            } else {
                $value = mb_strtolower($value);
            }
            $normalized[$field] = $value;
        }
        return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}');
    }
}
