<?php

namespace App\Http\Controllers;

use App\Services\CJdropshipping;
use App\Services\SupabaseData;
use App\Services\CurrencyRates;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class AdminSourcingController extends Controller
{
    public function index(Request $request, CJdropshipping $cj, CurrencyRates $fx): View
    {
        $results = [];
        $total = 0;
        $connectionError = null;
        $exchangeRate = null;
        $exchangeRateError = null;
        try { $exchangeRate = $fx->usdToNgn(); } catch (RuntimeException $e) { $exchangeRateError = $e->getMessage(); }
        if ($request->filled('q')) {
            try {
                $data = $cj->searchProducts($request->string('q')->toString(), (int) $request->input('page', 1));
                $results = $data['products'];
                $total = $data['total'];
            } catch (RuntimeException $e) {
                $connectionError = $e->getMessage();
            } catch (\Throwable $e) {
                report($e);
                $connectionError = 'The CJ request could not be completed. Check your API key and try again.';
            }
        }

        return view('admin.sourcing', compact('results', 'total', 'connectionError', 'exchangeRate', 'exchangeRateError'));
    }

    public function import(Request $request, CJdropshipping $cj, CurrencyRates $fx, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate(['source_product_id' => ['required', 'string', 'max:200']]);

        try {
            // Fetch authoritative details from CJ rather than trusting editable browser fields.
            $details = $cj->productDetails($data['source_product_id']);
            $name = trim((string) ($details['productNameEn'] ?? ''));
            $image = (string) ($details['bigImage'] ?? '');
            $price = (float) ($details['sellPrice'] ?? 0);

            if ($name === '' || $image === '' || !filter_var($image, FILTER_VALIDATE_URL) || $price <= 0) {
                throw new RuntimeException('CJ did not return a complete product name, image and valid source price.');
            }

            // CJ product/query does not guarantee inventory. Use the dedicated real-time inventory endpoint.
            $inventoryData = $cj->inventoryByProduct($data['source_product_id']);
            $inventory = 0;
            foreach (($inventoryData['inventories'] ?? []) as $warehouse) {
                $inventory += max(0, (int) ($warehouse['totalInventoryNum'] ?? 0));
            }
            $variantInventory = [];
            $originCountryCode = '';
            foreach (($inventoryData['inventories'] ?? []) as $warehouse) {
                if ((int) ($warehouse['totalInventoryNum'] ?? 0) > 0 && !empty($warehouse['countryCode'])) {
                    $originCountryCode = strtoupper((string) $warehouse['countryCode']);
                    break;
                }
            }
            foreach (($inventoryData['variantInventories'] ?? []) as $variantStock) {
                $variantId = (string) ($variantStock['vid'] ?? '');
                $variantTotal = 0;
                foreach (($variantStock['inventory'] ?? []) as $warehouse) {
                    $variantTotal += max(0, (int) ($warehouse['totalInventory'] ?? 0));
                }
                if ($variantId !== '') $variantInventory[$variantId] = $variantTotal;
            }

            $sourceVariants = [];
            foreach (($details['variants'] ?? []) as $variant) {
                $variantId = (string) ($variant['vid'] ?? '');
                $variantStock = $variantInventory[$variantId] ?? 0;
                $sourceVariants[] = [
                    'id' => $variantId,
                    'sku' => (string) ($variant['variantSku'] ?? ''),
                    'name' => (string) ($variant['variantNameEn'] ?? $variant['variantKey'] ?? 'Standard'),
                    'options' => (string) ($variant['variantKey'] ?? ''),
                    'price_usd' => (float) ($variant['variantSellPrice'] ?? $price),
                    'stock' => $variantStock,
                    'image_url' => (string) ($variant['variantImage'] ?? ''),
                ];
            }
            // Prefer the sum of variant inventory to avoid counting warehouse totals twice.
            if ($variantInventory) $inventory = array_sum($variantInventory);
            $exchangeRate = $fx->usdToNgn();
            $sourceCostNgn = round($price * $exchangeRate, 2);
            $defaultMarkup = max(0, (float) config('sourcing.default_markup_ngn', 0));
            foreach ($sourceVariants as &$sourceVariant) {
                $variantCostNgn = round((float)$sourceVariant['price_usd'] * $exchangeRate, 2);
                $sourceVariant['source_cost_ngn'] = $variantCostNgn;
                $sourceVariant['markup_amount_ngn'] = $defaultMarkup;
                $sourceVariant['price_ngn'] = round($variantCostNgn + $defaultMarkup, 2);
            }
            unset($sourceVariant);

            $slug = Str::slug($name).'-'.Str::lower(substr(sha1($data['source_product_id']), 0, 8));
            $payload = [
                'name' => Str::limit($name, 190, ''),
                'slug' => $slug,
                'description' => Str::limit(strip_tags((string) ($details['description'] ?? '')), 8000, ''),
                'price' => round($sourceCostNgn + $defaultMarkup, 2),
                'currency' => 'NGN',
                'source_exchange_rate' => $exchangeRate,
                'source_cost_ngn' => $sourceCostNgn,
                'markup_amount_ngn' => $defaultMarkup,
                'source_price' => $price,
                'source_currency' => 'USD',
                'stock_quantity' => $inventory,
                'image_url' => $image,
                'origin_country' => 'International',
                'shipping_info' => 'Supplier: CJdropshipping. Confirm destination-specific shipping options and delivery estimates before publishing.',
                'status' => 'draft',
                'source_provider' => 'cj',
                'source_product_id' => $data['source_product_id'],
                'source_origin_country_code' => $originCountryCode ?: null,
                'source_sku' => (string) ($details['productSku'] ?? ''),
                'source_variant_count' => count($sourceVariants),
                'source_variant_data' => $sourceVariants,
                'last_source_sync_at' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ];

            $token = (string) session('supabase.access_token');
            $existing = $db->select('products', ['select' => 'id', 'source_provider' => 'eq.cj', 'source_product_id' => 'eq.'.$data['source_product_id'], 'limit' => 1], $token);
            if ($existing) {
                $db->update('products', ['id' => 'eq.'.$existing[0]['id']], $payload, $token);
                return redirect()->route('admin.sourcing', ['q' => $request->input('q')])->with('status', 'CJ product details refreshed. The listing remains a draft for your review.');
            }

            $db->insert('products', $payload, $token);
            return redirect()->route('admin.sourcing', ['q' => $request->input('q')])->with('status', 'Product imported as a draft. CJ stock and live USD/NGN conversion were checked. Set your NGN markup before publishing.');
        } catch (RuntimeException $e) {
            return back()->withErrors(['sourcing' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors(['sourcing' => 'The supplier request could not be completed. Check your API connection and try again.']);
        }
    }
}
