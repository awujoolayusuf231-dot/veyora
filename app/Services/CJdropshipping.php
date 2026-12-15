<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CJdropshipping
{
    private function baseUrl(): string
    {
        return rtrim((string) config('sourcing.cj.api_base_url'), '/');
    }

    private function accessToken(): string
    {
        $token = Cache::get('veyora.cj.access_token');
        if (is_string($token) && $token !== '') {
            return $token;
        }

        $apiKey = (string) config('sourcing.cj.api_key');
        if ($apiKey === '') {
            throw new RuntimeException('CJdropshipping is not connected yet. Add CJ_API_KEY to your private .env file.');
        }

        $response = Http::acceptJson()->asJson()->timeout(25)
            ->post($this->baseUrl().'/authentication/getAccessToken', ['apiKey' => $apiKey]);
        $body = $response->json();

        if (!$response->successful() || (int) ($body['code'] ?? 0) !== 200 || empty($body['data']['accessToken'])) {
            $message = $body['message'] ?? 'CJ authentication failed.';
            throw new RuntimeException('CJdropshipping connection failed: '.$message);
        }

        $token = (string) $body['data']['accessToken'];
        $expiry = !empty($body['data']['accessTokenExpiryDate']) ? strtotime($body['data']['accessTokenExpiryDate']) : false;
        $ttl = $expiry ? max(60, $expiry - time() - 600) : 60 * 60 * 24 * 150;
        Cache::put('veyora.cj.access_token', $token, $ttl);

        return $token;
    }

    private function get(string $path, array $query = []): array
    {
        $token = $this->accessToken();
        $response = Http::acceptJson()->withHeaders(['CJ-Access-Token' => $token])
            ->timeout(30)->get($this->baseUrl().$path, $query);
        $body = $response->json();

        if ((int) ($body['code'] ?? 0) === 1600001 || $response->status() === 401) {
            Cache::forget('veyora.cj.access_token');
            $token = $this->accessToken();
            $response = Http::acceptJson()->withHeaders(['CJ-Access-Token' => $token])
                ->timeout(30)->get($this->baseUrl().$path, $query);
            $body = $response->json();
        }

        if (!$response->successful() || (int) ($body['code'] ?? 0) !== 200) {
            $message = $body['message'] ?? 'CJ returned an unexpected response.';
            throw new RuntimeException('CJ product request failed: '.$message);
        }

        return $body['data'] ?? [];
    }

    private function post(string $path, array $payload = []): array
    {
        $token = $this->accessToken();
        $response = Http::acceptJson()->asJson()->withHeaders(['CJ-Access-Token' => $token])
            ->timeout(35)->post($this->baseUrl().$path, $payload);
        $body = $response->json();

        if ((int) ($body['code'] ?? 0) === 1600001 || $response->status() === 401) {
            Cache::forget('veyora.cj.access_token');
            $token = $this->accessToken();
            $response = Http::acceptJson()->asJson()->withHeaders(['CJ-Access-Token' => $token])
                ->timeout(35)->post($this->baseUrl().$path, $payload);
            $body = $response->json();
        }

        if (!$response->successful() || (int) ($body['code'] ?? 0) !== 200) {
            $message = $body['message'] ?? 'CJ returned an unexpected response.';
            throw new RuntimeException('CJ logistics request failed: '.$message);
        }

        return $body['data'] ?? [];
    }

    /** Calculate current shipping options for one origin country and destination. */
    public function freightCalculate(string $originCountryCode, string $destinationCountryCode, array $products, ?string $postalCode = null): array
    {
        $payload = [
            'startCountryCode' => strtoupper($originCountryCode),
            'endCountryCode' => strtoupper($destinationCountryCode),
            'products' => array_values(array_map(static fn (array $item) => [
                'vid' => (string) $item['vid'],
                'quantity' => (int) $item['quantity'],
            ], $products)),
        ];
        if ($postalCode) $payload['zip'] = $postalCode;

        $data = $this->post('/logistic/freightCalculate', $payload);
        return is_array($data) ? $data : [];
    }

    /** Create a CJ dropshipping order without confirming or paying it. */
    public function createDropshippingOrder(array $payload): array
    {
        return $this->post('/shopping/order/createOrderV2', $payload);
    }

    /** Confirm a previously-created CJ order. This does not itself pay the supplier. */
    public function confirmOrder(string $orderId): array
    {
        $token = $this->accessToken();
        $response = Http::acceptJson()->asJson()->withHeaders(['CJ-Access-Token' => $token])
            ->timeout(35)->patch($this->baseUrl().'/shopping/order/confirmOrder', ['orderId' => $orderId]);
        $body = $response->json();

        if ((int) ($body['code'] ?? 0) === 1600001 || $response->status() === 401) {
            Cache::forget('veyora.cj.access_token');
            $token = $this->accessToken();
            $response = Http::acceptJson()->asJson()->withHeaders(['CJ-Access-Token' => $token])
                ->timeout(35)->patch($this->baseUrl().'/shopping/order/confirmOrder', ['orderId' => $orderId]);
            $body = $response->json();
        }

        if (!$response->successful() || (int) ($body['code'] ?? 0) !== 200) {
            throw new RuntimeException('CJ order confirmation failed: '.($body['message'] ?? 'Unexpected CJ response.'));
        }

        return is_array($body['data'] ?? null) ? $body['data'] : ['result' => $body['data'] ?? null];
    }

    /** Fetch one CJ order so Veyora can reconcile uncertain payment responses. */
    public function orderDetails(string $orderId): array
    {
        return $this->get('/shopping/order/getOrderDetail', ['orderId' => $orderId]);
    }

    /** Pay a confirmed CJ order from the connected CJ account balance. */
    public function payBalance(string $shipmentOrderId, ?string $payId = null): array
    {
        $payload = ['shipmentOrderId' => $shipmentOrderId];
        if ($payId) $payload['payId'] = $payId;
        return $this->post('/shopping/pay/payBalanceV2', $payload);
    }

    public function searchProducts(string $keyword, int $page = 1): array
    {
        $data = $this->get('/product/listV2', [
            'keyWord' => $keyword,
            'page' => max(1, min(1000, $page)),
            'size' => 24,
            'features' => 'enable_description,enable_category',
        ]);

        $products = [];
        foreach (($data['content'] ?? []) as $group) {
            foreach (($group['productList'] ?? []) as $product) {
                $products[] = $product;
            }
        }

        return ['products' => $products, 'total' => (int) ($data['totalRecords'] ?? 0), 'page' => (int) ($data['pageNumber'] ?? $page)];
    }

    public function productDetails(string $productId): array
    {
        return $this->get('/product/query', ['pid' => $productId]);
    }

    public function inventoryByProduct(string $productId): array
    {
        return $this->get('/product/stock/getInventoryByPid', ['pid' => $productId]);
    }
}
