<?php

namespace App\\Http\\Controllers;

use App\\Services\\SupabaseApiException;
use App\\Services\\SupabaseData;
use Illuminate\\Support\\Str;
use Illuminate\\View\\View;

class PublicStoreController extends Controller
{
    public function show(string $supplierId, SupabaseData $db): View
    {
        abort_unless(Str::isUuid($supplierId), 404);

        $profiles = $db->adminSelect('supplier_profiles', [
            'select'=>'id,business_name,country,supplier_type,verification_status',
            'id'=>'eq.'.$supplierId,
            'limit'=>1,
        ]);
        $store = $profiles[0] ?? null;
        abort_unless($store, 404);

        $products = $db->adminSelect('products', [
            'select'=>'id,name,slug,description,price,currency,image_url,stock_quantity,origin_country,shipping_info',
            'supplier_id'=>'eq.'.$supplierId,
            'status'=>'eq.active',
            'order'=>'created_at.desc',
            'limit'=>100,
        ]);

        $reviews = [];
        $ratingAverage = 0.0;
        $reviewsUnavailable = false;
        try {
            $reviews = $db->adminSelect('order_reviews', [
                'select'=>'id,reviewer_name,rating,review,created_at',
                'reviewee_id'=>'eq.'.$supplierId,
                'reviewer_role'=>'eq.buyer',
                'reviewee_role'=>'eq.seller',
                'order'=>'created_at.desc',
                'limit'=>12,
            ]);
            if ($reviews) {
                $ratingAverage = round(array_sum(array_map(fn ($review) => (int) $review['rating'], $reviews)) / count($reviews), 1);
            }
        } catch (SupabaseApiException $exception) {
            if (! $exception->isMissingTable('order_reviews') && ! $exception->isMissingColumn('order_reviews')) {
                throw $exception;
            }
            $reviewsUnavailable = true;
        }

        $store['public_slug'] = Str::slug((string) ($store['business_name'] ?: 'veyora-store')) ?: 'veyora-store';

        return view('stores.show', compact('store', 'products', 'reviews', 'ratingAverage', 'reviewsUnavailable'));
    }
}
