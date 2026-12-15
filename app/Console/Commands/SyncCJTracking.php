<?php

namespace App\Console\Commands;

use App\Services\CJdropshipping;
use App\Services\SupabaseData;
use Illuminate\Console\Command;
use Throwable;

class SyncCJTracking extends Command
{
    protected $signature = 'veyora:cj-tracking-sync';
    protected $description = 'Refresh paid CJ order statuses and customer tracking details';

    public function handle(CJdropshipping $cj, SupabaseData $db): int
    {
        try {
            $rows = $db->adminSelect('cj_fulfillment_orders', [
                'select'=>'id,order_id,cj_order_id,status,cj_order_status',
                'status'=>'eq.paid',
                'order'=>'updated_at.asc',
                'limit'=>200,
            ]);
        } catch (Throwable $e) {
            $this->error('CJ tracking sync could not start: '.$e->getMessage());
            return self::FAILURE;
        }

        $updated = 0;
        $failed = 0;
        foreach ($rows as $row) {
            if (in_array(strtoupper((string)($row['cj_order_status'] ?? '')), ['SHIPPED','DELIVERED','CANCELLED'], true)) continue;
            if (empty($row['cj_order_id'])) continue;
            try {
                $details = $cj->orderDetails((string)$row['cj_order_id']);
                $cjStatus = strtoupper((string)($details['orderStatus'] ?? ''));
                $db->adminUpdate('cj_fulfillment_orders', ['id'=>'eq.'.$row['id']], [
                    'cj_order_status'=>$cjStatus ?: null,
                    'tracking_number'=>$details['trackNumber'] ?? null,
                    'tracking_provider'=>$details['trackingProvider'] ?? null,
                    'tracking_url'=>$details['trackingUrl'] ?? null,
                    'supplier_response'=>$details,
                    'last_synced_at'=>now()->toIso8601String(),
                    'updated_at'=>now()->toIso8601String(),
                ]);
                $updated++;
                $this->line('Updated CJ tracking for '.$row['cj_order_id'].' · '.($cjStatus ?: 'status unavailable'));
                usleep(250000);
            } catch (Throwable $e) {
                $failed++;
                $this->warn('Could not sync CJ order '.$row['cj_order_id'].': '.$e->getMessage());
                usleep(250000);
            }
        }

        $this->info("CJ tracking sync finished. Updated: {$updated}; failed: {$failed}.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
