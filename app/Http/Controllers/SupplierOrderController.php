<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use App\Services\SupabaseApiException;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use RuntimeException;

class SupplierOrderController extends Controller
{
    public function dashboard(SupabaseData $db): View
    {
        $token = (string) session('supabase.access_token');
        $uid = (string) session('supabase.user.id');
        $items = $db->select('order_items', ['select'=>'id,order_id','supplier_id'=>'eq.'.$uid,'limit'=>500], $token);
        $orderIds = array_values(array_unique(array_column($items, 'order_id')));
        $orders = [];
        $shipments = [];
        if ($orderIds) {
            $in = 'in.('.implode(',', $orderIds).')';
            $orders = $db->select('orders', ['select'=>'id,status,payment_status','id'=>$in,'order'=>'created_at.desc'], $token);
            $shipments = $db->select('shipments', ['select'=>'id,status','supplier_id'=>'eq.'.$uid,'order_id'=>$in], $token);
        }
        $reviewsUnavailable = false;
        try {
            $receivedReviews = $db->adminSelect('order_reviews', [
                'select'=>'id,order_id,reviewer_name,rating,review,created_at',
                'reviewee_id'=>'eq.'.$uid,'reviewer_role'=>'eq.buyer','order'=>'created_at.desc','limit'=>500,
            ]);
        } catch (SupabaseApiException $exception) {
            if (! $exception->isMissingTable('order_reviews') && ! $exception->isMissingColumn('order_reviews')) {
                throw $exception;
            }
            $receivedReviews = [];
            $reviewsUnavailable = true;
        }
        $ratingAverage = $receivedReviews ? round(array_sum(array_map(fn($review)=>(int)$review['rating'],$receivedReviews))/count($receivedReviews),1) : 0;
        $stats = [
            'orders'=>count($orders),
            'paid_orders'=>count(array_filter($orders, fn($order) => ($order['payment_status'] ?? '') === 'paid')),
            'to_fulfil'=>count(array_filter($orders, fn($order) => ($order['payment_status'] ?? '') === 'paid' && !in_array(($order['status'] ?? ''), ['shipped','delivered','cancelled'], true))),
            'in_transit'=>count(array_filter($shipments, fn($shipment) => in_array(($shipment['status'] ?? ''), ['picked_up','in_transit','out_for_delivery'], true))),
            'delivered'=>count(array_filter($shipments, fn($shipment) => ($shipment['status'] ?? '') === 'delivered')),
            'rating_average'=>$ratingAverage,
            'rating_count'=>count($receivedReviews),
        ];
        return view('supplier.dashboard', compact('stats', 'reviewsUnavailable'));
    }

    public function index(SupabaseData $db): View
    {
        $token = (string) session('supabase.access_token');
        $uid = (string) session('supabase.user.id');
        $items = $db->select('order_items', ['select'=>'id,order_id,product_name,quantity,unit_price,line_total','supplier_id'=>'eq.'.$uid,'order'=>'order_id.desc','limit'=>500], $token);
        $orderIds = array_values(array_unique(array_column($items, 'order_id')));
        $orders = [];
        $shipments = [];
        if ($orderIds) {
            $in = 'in.('.implode(',', $orderIds).')';
            $orders = $db->select('orders', ['select'=>'id,order_number,status,payment_status,currency,customer_id,shipping_name,shipping_phone,shipping_address,shipping_city,shipping_state,created_at','id'=>$in,'order'=>'created_at.desc'], $token);
            $shipments = $db->select('shipments', ['select'=>'*','supplier_id'=>'eq.'.$uid,'order_id'=>$in,'order'=>'created_at.desc'], $token);
        }
        $itemsByOrder = [];
        foreach ($items as $item) $itemsByOrder[$item['order_id']][] = $item;
        $shipmentsByOrder = [];
        foreach ($shipments as $shipment) $shipmentsByOrder[$shipment['order_id']][] = $shipment;
        $buyerIds = array_values(array_unique(array_filter(array_column($orders,'customer_id'))));
        $buyerNames = [];
        if ($buyerIds) {
            $buyerProfiles = $db->adminSelect('profiles', ['select'=>'id,full_name','id'=>'in.('.implode(',', $buyerIds).')','limit'=>500]);
            foreach ($buyerProfiles as $profile) $buyerNames[$profile['id']] = $profile['full_name'] ?: 'Veyora buyer';
        }
        $reviewsUnavailable = false;
        try {
            $receivedReviews = $db->adminSelect('order_reviews', [
                'select'=>'id,order_id,reviewer_name,rating,review,created_at',
                'reviewee_id'=>'eq.'.$uid,'reviewer_role'=>'eq.buyer','order'=>'created_at.desc','limit'=>500,
            ]);
            $sellerReviews = $db->adminSelect('order_reviews', [
                'select'=>'id,order_id,reviewer_id,reviewee_id,rating,review,created_at',
                'reviewer_id'=>'eq.'.$uid,'reviewer_role'=>'eq.seller','order'=>'created_at.desc','limit'=>500,
            ]);
        } catch (SupabaseApiException $exception) {
            if (! $exception->isMissingTable('order_reviews') && ! $exception->isMissingColumn('order_reviews')) {
                throw $exception;
            }
            $receivedReviews = [];
            $sellerReviews = [];
            $reviewsUnavailable = true;
        }
        $sellerReviewByOrder = [];
        foreach ($sellerReviews as $review) $sellerReviewByOrder[$review['order_id']] = $review;
        $receivedReviewsByOrder = [];
        foreach ($receivedReviews as $review) $receivedReviewsByOrder[$review['order_id']] = $review;
        return view('supplier.orders', compact('orders','itemsByOrder','shipmentsByOrder','buyerNames','sellerReviewByOrder','receivedReviewsByOrder','reviewsUnavailable'));
    }

    public function updateShipment(Request $request, string $id, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'carrier'=>'nullable|string|max:120',
            'tracking_number'=>'nullable|string|max:180',
            'tracking_url'=>'nullable|url|max:1000',
            'status'=>'required|in:pending,ready_for_pickup,picked_up,in_transit,out_for_delivery,delivered,failed,returned',
            'notes'=>'nullable|string|max:1000',
            'estimated_delivery_at'=>'nullable|date',
        ]);
        if (in_array($data['status'], ['picked_up','in_transit','out_for_delivery','delivered'], true) && empty($data['tracking_number'])) {
            return back()->withErrors(['shipment'=>'Add a tracking number before marking this shipment as dispatched.']);
        }

        $token = (string) session('supabase.access_token');
        $supplierId = (string) session('supabase.user.id');
        try {
            $before = $db->select('shipments', ['select'=>'id,order_id,status','id'=>'eq.'.$id,'supplier_id'=>'eq.'.$supplierId,'limit'=>1], $token);
            abort_unless($before, 404);
            $shipment = $before[0];
            $oldStatus = (string) ($shipment['status'] ?? '');

            if ($data['status'] === 'delivered') $data['delivered_at'] = now()->toIso8601String();
            if (in_array($data['status'], ['picked_up','in_transit','out_for_delivery'], true)) $data['shipped_at'] = now()->toIso8601String();
            $data['updated_at'] = now()->toIso8601String();
            $db->update('shipments', ['id'=>'eq.'.$id,'supplier_id'=>'eq.'.$supplierId], $data, $token);

            // Reconcile the parent order from all supplier shipment states.
            $orderRows = $db->adminSelect('orders', ['select'=>'id,customer_id,payment_status,status,order_number','id'=>'eq.'.$shipment['order_id'],'limit'=>1]);
            $order = $orderRows[0] ?? null;
            if ($order && ($order['payment_status'] ?? '') === 'paid') {
                $allShipments = $db->adminSelect('shipments', ['select'=>'id,status','order_id'=>'eq.'.$shipment['order_id']]);
                $statuses = array_column($allShipments, 'status');
                $nextOrderStatus = null;
                if ($statuses && count(array_filter($statuses, fn($value) => $value === 'delivered')) === count($statuses)) {
                    $nextOrderStatus = 'delivered';
                } elseif (array_intersect($statuses, ['picked_up','in_transit','out_for_delivery','delivered'])) {
                    $nextOrderStatus = 'shipped';
                } elseif ($statuses) {
                    $nextOrderStatus = 'processing';
                }

                if ($nextOrderStatus && $nextOrderStatus !== ($order['status'] ?? null)) {
                    $db->adminUpdate('orders', ['id'=>'eq.'.$shipment['order_id']], ['status'=>$nextOrderStatus,'updated_at'=>now()->toIso8601String()]);
                }

                if ($oldStatus !== $data['status']) {
                    $labels = [
                        'pending'=>'Shipment pending', 'ready_for_pickup'=>'Ready for pickup',
                        'picked_up'=>'Package picked up', 'in_transit'=>'Package in transit',
                        'out_for_delivery'=>'Out for delivery', 'delivered'=>'Package delivered',
                        'failed'=>'Delivery attempt failed', 'returned'=>'Package returned',
                    ];
                    app(\App\Services\NotificationService::class)->notify(
                        (string)$order['customer_id'],
                        'Order '.$order['order_number'].' update',
                        $labels[$data['status']] ?? 'Your shipment status has changed.',
                        'shipping',
                        route('orders.show', $shipment['order_id']),
                        'shipment:'.$id.':'.$oldStatus.':'.$data['status']
                    );
                }
            }

            return back()->with('status','Shipment tracking updated and the customer order timeline has been refreshed.');
        } catch (RuntimeException $e) {
            report($e);
            return back()->withErrors(['shipment'=>'Tracking was saved, but order status or customer notification could not be fully synchronized. Please check the admin order screen.']);
        }
    }
}
