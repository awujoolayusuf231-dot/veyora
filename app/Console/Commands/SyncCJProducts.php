<?php

namespace App\Console\Commands;

use App\Services\CJdropshipping;
use App\Services\CurrencyRates;
use App\Services\SupabaseData;
use Illuminate\Console\Command;
use Throwable;

class SyncCJProducts extends Command
{
    protected $signature = 'veyora:cj-sync';
    protected $description = 'Refresh linked CJ product stock and USD-to-NGN supplier costs';

    public function handle(CJdropshipping $cj, CurrencyRates $fx, SupabaseData $db): int
    {
        try {
            $rate = $fx->usdToNgn();
            $products = [];
            $offset = 0;
            do {
                $batch = $db->adminSelect('products', [
                    'select' => 'id,name,source_product_id,source_price,markup_amount_ngn,source_variant_data',
                    'source_provider' => 'eq.cj',
                    'source_product_id' => 'not.is.null',
                    'order' => 'id.asc',
                    'limit' => 500,
                    'offset' => $offset,
                ]);
                $products = array_merge($products, $batch);
                $offset += count($batch);
            } while (count($batch) === 500);
        } catch (Throwable $e) {
            $this->error('CJ sync could not start: '.$e->getMessage());
            return self::FAILURE;
        }

        $updated = 0;
        $failed = 0;
        foreach ($products as $product) {
            try {
                $pid = (string) ($product['source_product_id'] ?? '');
                if ($pid === '') continue;
                $details = $cj->productDetails($pid);
                $usd = (float) ($details['sellPrice'] ?? $product['source_price'] ?? 0);
                if ($usd <= 0) throw new \RuntimeException('CJ did not return a valid supplier price.');

                $inventoryData = $cj->inventoryByProduct($pid);
                $originCountryCode = '';
                foreach (($inventoryData['inventories'] ?? []) as $warehouse) {
                    if ((int)($warehouse['totalInventoryNum'] ?? 0) > 0 && !empty($warehouse['countryCode'])) {
                        $originCountryCode = strtoupper((string)$warehouse['countryCode']);
                        break;
                    }
                }
                $markup = max(0, (float) ($product['markup_amount_ngn'] ?? 0));
                $stockById = [];
                foreach (($inventoryData['variantInventories'] ?? []) as $variant) {
                    $qty = 0;
                    foreach (($variant['inventory'] ?? []) as $warehouse) {
                        $qty += max(0, (int) ($warehouse['totalInventory'] ?? 0));
                        if ($originCountryCode === '' && $qty > 0 && !empty($warehouse['countryCode'])) {
                            $originCountryCode = strtoupper((string)$warehouse['countryCode']);
                        }
                    }
                    $variantId = (string) ($variant['vid'] ?? '');
                    if ($variantId !== '') $stockById[$variantId] = $qty;
                }

                $savedVariants = [];
                foreach (($details['variants'] ?? []) as $variant) {
                    $variantId = (string) ($variant['vid'] ?? '');
                    if ($variantId === '') continue;
                    $savedVariants[] = [
                        'id' => $variantId,
                        'sku' => (string) ($variant['variantSku'] ?? ''),
                        'name' => (string) ($variant['variantNameEn'] ?? $variant['variantKey'] ?? 'Standard'),
                        'options' => (string) ($variant['variantKey'] ?? ''),
                        'price_usd' => (float) ($variant['variantSellPrice'] ?? $usd),
                        'stock' => (int) ($stockById[$variantId] ?? 0),
                        'source_cost_ngn' => round((float)($variant['variantSellPrice'] ?? $usd) * $rate, 2),
                        'markup_amount_ngn' => $markup,
                        'price_ngn' => round(((float)($variant['variantSellPrice'] ?? $usd) * $rate) + $markup, 2),
                        'image_url' => (string) ($variant['variantImage'] ?? ''),
                    ];
                }

                if ($savedVariants) {
                    $stock = array_sum(array_column($savedVariants, 'stock'));
                } else {
                    $stock = 0;
                    foreach (($inventoryData['inventories'] ?? []) as $warehouse) {
                        $stock += max(0, (int) ($warehouse['totalInventoryNum'] ?? 0));
                    }
                }

                $costNgn = round($usd * $rate, 2);
                $db->adminUpdate('products', ['id' => 'eq.'.$product['id']], [
                    'source_price' => $usd,
                    'source_currency' => 'USD',
                    'source_exchange_rate' => $rate,
                    'source_cost_ngn' => $costNgn,
                    'markup_amount_ngn' => $markup,
                    'price' => round($costNgn + $markup, 2),
                    'stock_quantity' => $stock,
                    'source_origin_country_code' => $originCountryCode ?: null,
                    'source_variant_data' => $savedVariants ?: ($product['source_variant_data'] ?? []),
                    'source_variant_count' => count($savedVariants ?: ($product['source_variant_data'] ?? [])),
                    'last_source_sync_at' => now()->toIso8601String(),
                    'updated_at' => now()->toIso8601String(),
                ]);
                $updated++;
                $this->line('Synced: '.($product['name'] ?? $pid).' | stock '.$stock);
            } catch (Throwable $e) {
                $failed++;
                $this->warn('Skipped '.($product['name'] ?? ($product['source_product_id'] ?? 'CJ product')).': '.$e->getMessage());
            }
        }

        $this->info("CJ sync finished. Updated: {$updated}; failed: {$failed}; USD/NGN: ".number_format($rate, 2));
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
