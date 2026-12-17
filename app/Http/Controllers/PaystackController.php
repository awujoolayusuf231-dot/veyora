<?php
namespace App\Http\Controllers;

use App\Services\Payments\PaymentGatewayInterface;
use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class PaystackController extends Controller
{
    public function callback(Request $request, SupabaseData $db): RedirectResponse
    {
        $reference = (string) ($request->query('reference') ?: $request->query('trxref', ''));
        if ($reference === '') return redirect()->route('account')->withErrors(['payment'=>'We could not identify this payment.']);

        try {
            $orderRows = $db->adminSelect('orders', ['select'=>'id','payment_reference'=>'eq.'.$reference,'limit'=>1]);
            if (!$orderRows) {
                app(SellerSubscriptionController::class)->completeInitialPayment($reference, $db, app(\App\Services\Paystack::class));
                $payments = $db->adminSelect('seller_subscription_payments', ['select'=>'supplier_id,status','paystack_reference'=>'eq.'.$reference,'limit'=>1]);
                $payment = $payments[0] ?? null;
                if (!$payment || ($payment['status'] ?? '') !== 'success') return redirect()->route('login')->withErrors(['subscription'=>'Subscription payment is awaiting confirmation.']);
                if ((string)session('supabase.user.id','') === (string)$payment['supplier_id']) return redirect()->route('supplier.subscription')->with('status','Subscription payment confirmed successfully.');
                session(['url.intended'=>route('supplier.subscription')]);
                return redirect()->route('login')->with('status','Subscription payment confirmed. Sign in to manage your membership.');
            }

            $this->verifyAndUpdate($reference, $db);
            $rows = $db->adminSelect('orders', ['select'=>'id,customer_id,payment_status,order_number','payment_reference'=>'eq.'.$reference,'limit'=>1]);
            $order = $rows[0] ?? null;
            if (!$order || ($order['payment_status'] ?? '') !== 'paid') return redirect()->route('account')->withErrors(['payment'=>'Payment confirmation is still processing.']);
            $userId = (string) session('supabase.user.id', '');
            if ($userId !== '' && hash_equals((string)$order['customer_id'], $userId)) return redirect()->route('orders.show', $order['id'])->with('status', 'Payment successful. Order '.$order['order_number'].' confirmed.');
            if ($userId !== '') return redirect()->route('account')->withErrors(['payment'=>'This payment belongs to a different Veyora account.']);
            session(['url.intended'=>route('orders.show', $order['id'])]);
            return redirect()->route('login')->with('status', 'Payment successful. Sign in to view your confirmed order.');
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('account')->withErrors(['payment'=>'We received your payment return but could not finish confirming it. Contact support with your Paystack reference.']);
        }
    }

    public function webhook(Request $request, SupabaseData $db): JsonResponse
    {
        try {
            $paystack = app(PaymentGatewayInterface::class);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message'=>'Payment verification is temporarily unavailable.'], 503);
        }

        if ((string) config('paystack.secret_key') === '') {
            return response()->json(['message'=>'Payment verification is temporarily unavailable.'], 503);
        }

        if (!$paystack->validWebhookSignature($request->getContent(), $request->header('x-paystack-signature'))) return response()->json(['message'=>'Invalid signature.'], 401);
        $event = $request->json()->all();
        $eventName = (string)($event['event'] ?? '');

        if (in_array($eventName, ['invoice.payment_failed','invoice.update','subscription.not_renew','subscription.disable'], true)) {
            try {
                $handled = app(SellerSubscriptionController::class)->handleRenewalEvent($event, $db);
                return $handled ? response()->json(['received'=>true]) : response()->json(['message'=>'Subscription renewal could not be matched.'], 422);
            } catch (\Throwable $e) { report($e); return response()->json(['message'=>'Subscription renewal could not be processed.'], 422); }
        }

        if ($eventName !== 'charge.success') return response()->json(['received'=>true]);
        if (data_get($event,'data.subscription.subscription_code') || data_get($event,'data.subscription_code')) {
            try {
                $handled = app(SellerSubscriptionController::class)->handleRenewalEvent($event, $db);
                return $handled ? response()->json(['received'=>true]) : response()->json(['message'=>'Recurring subscription payment could not be reconciled.'], 422);
            } catch (\Throwable $e) { report($e); return response()->json(['message'=>'Recurring subscription payment could not be processed.'], 422); }
        }
        $reference = (string) data_get($event, 'data.reference', '');
        if ($reference === '') return response()->json(['message'=>'Missing reference.'], 422);
        try {
            $orders = $db->adminSelect('orders', ['select'=>'id','payment_reference'=>'eq.'.$reference,'limit'=>1]);
            if (!$orders) app(SellerSubscriptionController::class)->completeInitialPayment($reference, $db, app(\App\Services\Paystack::class));
            else $this->verifyAndUpdate($reference, $db, $paystack);
            return response()->json(['received'=>true]);
        } catch (\Throwable $e) { report($e); return response()->json(['message'=>'Payment could not be verified.'], 422); }
    }

    private function verifyAndUpdate(string $reference, SupabaseData $db, ?PaymentGatewayInterface $paystack = null): void
    {
        $rows = $db->adminSelect('orders', ['select'=>'id,customer_id,order_number,total,payment_status,payment_reference','payment_reference'=>'eq.'.$reference,'limit'=>1]);
        $order = $rows[0] ?? null;
        if (!$order) throw new RuntimeException('We could not find an order for this payment reference.');
        if (($order['payment_status'] ?? '') !== 'paid') {
            $paystack ??= app(PaymentGatewayInterface::class);
            $transaction = $paystack->verify($reference);
            $expectedKobo = (int) round(((float)$order['total']) * 100);
            $verified = ($transaction['status'] ?? '') === 'success'
                && strtoupper((string)($transaction['currency'] ?? '')) === 'NGN'
                && (int)($transaction['amount'] ?? 0) === $expectedKobo
                && (string)($transaction['reference'] ?? '') === $reference;
            if (!$verified) {
                if (($transaction['status'] ?? '') === 'failed') $db->adminUpdate('orders', ['id'=>'eq.'.$order['id']], ['payment_status'=>'failed']);
                throw new RuntimeException('Paystack has not confirmed this payment as successful. The order remains unpaid.');
            }

            $result = $db->adminRpc('confirm_paid_order_and_deduct_stock', ['p_order_id'=>$order['id']]);
            if (($result['success'] ?? false) !== true) throw new RuntimeException('Payment was verified, but inventory confirmation needs administrator review.');
        }

        app(\App\Services\NotificationService::class)->notify((string)$order['customer_id'], 'Payment confirmed', 'Your payment for order '.$order['order_number'].' has been confirmed. We will keep you updated as it is prepared and shipped.', 'payment', route('orders.show', $order['id']), 'order-paid:'.$order['id']);
        try {
            $sellerItems = $db->adminSelect('order_items', ['select'=>'supplier_id','order_id'=>'eq.'.$order['id']]);
            foreach (array_unique(array_filter(array_column($sellerItems, 'supplier_id'))) as $supplierId) {
                app(\App\Services\NotificationService::class)->notify((string)$supplierId, 'You have a new paid order', 'Order '.$order['order_number'].' includes one or more of your products. Open your seller workspace to review fulfilment.', 'order', route('supplier.orders'), 'new-paid-order:'.$order['id']);
            }
        } catch (\Throwable $notificationError) {
            report($notificationError);
        }
    }
}
