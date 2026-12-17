<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use App\Services\SupabaseApiException;
use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

class OrderReviewController extends Controller
{
    public function storeBuyerReview(Request $request, string $orderId, string $supplierId, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'rating'=>'required|integer|min:1|max:5',
            'review'=>'nullable|string|max:2000',
        ]);

        $buyerId = (string) session('supabase.user.id');
        try {
            $order = $this->deliveredPaidOrder($db, $orderId);
            abort_unless((string)$order['customer_id'] === $buyerId, 404);

            $items = $db->adminSelect('order_items', [
                'select'=>'id',
                'order_id'=>'eq.'.$orderId,
                'supplier_id'=>'eq.'.$supplierId,
                'limit'=>1,
            ]);
            abort_unless($items, 404);

            return $this->saveReview(
                $db, $orderId, $buyerId, $supplierId, 'buyer', 'seller',
                (int)$data['rating'], $data['review'] ?? null,
                'Your verified seller review has been submitted.',
                'A buyer has reviewed your store after a successful delivery.',
                route('supplier.orders')
            );
        } catch (SupabaseApiException $exception) {
            return back()->withErrors([
                'review' => $exception->isMissingTable('order_reviews')
                    ? 'Reviews are temporarily unavailable while the database is being updated. Please try again later.'
                    : 'We could not verify this order for a review. Please try again later.',
            ]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['review'=>$e->getMessage()]);
        }
    }

    public function storeSellerReview(Request $request, string $orderId, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'rating'=>'required|integer|min:1|max:5',
            'review'=>'nullable|string|max:2000',
        ]);

        $sellerId = (string) session('supabase.user.id');
        try {
            $order = $this->deliveredPaidOrder($db, $orderId);
            $items = $db->adminSelect('order_items', [
                'select'=>'id',
                'order_id'=>'eq.'.$orderId,
                'supplier_id'=>'eq.'.$sellerId,
                'limit'=>1,
            ]);
            abort_unless($items, 404);

            return $this->saveReview(
                $db, $orderId, $sellerId, (string)$order['customer_id'], 'seller', 'buyer',
                (int)$data['rating'], $data['review'] ?? null,
                'Your verified buyer review has been submitted.',
                'A seller has reviewed you after a successful delivery.',
                route('account')
            );
        } catch (SupabaseApiException $exception) {
            return back()->withErrors([
                'review' => $exception->isMissingTable('order_reviews')
                    ? 'Reviews are temporarily unavailable while the database is being updated. Please try again later.'
                    : 'We could not verify this order for a review. Please try again later.',
            ]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['review'=>$e->getMessage()]);
        }
    }

    private function deliveredPaidOrder(SupabaseData $db, string $orderId): array
    {
        $orders = $db->adminSelect('orders', [
            'select'=>'id,customer_id,status,payment_status,order_number',
            'id'=>'eq.'.$orderId,
            'limit'=>1,
        ]);
        $order = $orders[0] ?? null;
        abort_unless($order, 404);
        if (($order['payment_status'] ?? '') !== 'paid' || ($order['status'] ?? '') !== 'delivered') {
            throw new RuntimeException('Reviews become available only after payment is confirmed and the order is marked delivered.');
        }
        return $order;
    }

    private function saveReview(
        SupabaseData $db,
        string $orderId,
        string $reviewerId,
        string $revieweeId,
        string $reviewerRole,
        string $revieweeRole,
        int $rating,
        ?string $review,
        string $successMessage,
        string $notificationMessage,
        string $destination
    ): RedirectResponse {
        $existing = $db->adminSelect('order_reviews', [
            'select'=>'id',
            'order_id'=>'eq.'.$orderId,
            'reviewer_id'=>'eq.'.$reviewerId,
            'reviewee_id'=>'eq.'.$revieweeId,
            'reviewer_role'=>'eq.'.$reviewerRole,
            'limit'=>1,
        ]);
        if ($existing) {
            return back()->withErrors(['review'=>'You have already reviewed this person for this order. Reviews cannot be duplicated or changed.']);
        }

        $db->adminInsert('order_reviews', [
            'order_id'=>$orderId,
            'reviewer_id'=>$reviewerId,
            'reviewee_id'=>$revieweeId,
            'reviewer_role'=>$reviewerRole,
            'reviewee_role'=>$revieweeRole,
            'rating'=>$rating,
            'review'=>trim((string)$review) !== '' ? trim((string)$review) : null,
            'verified_delivery'=>true,
        ]);

        try {
            app(NotificationService::class)->notify(
                $revieweeId,
                'You received a verified review',
                $notificationMessage,
                'review',
                $destination,
                'order-review:'.$orderId.':'.$reviewerId.':'.$revieweeId
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return back()->with('status', $successMessage);
    }
}
