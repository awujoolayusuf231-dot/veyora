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
    public function callback(Request $request, PaymentGatewayInterface $paystack, SupabaseData $db): RedirectResponse
    {
        $reference = (string) ($request->query('reference') ?: $request->query('trxref', ''));
        if ($reference === '') return redirect()->route('account')->withErrors(['payment'=>'We could not identify this payment. Please contact Veyora support with your receipt.']);

        try {
            $this->verifyAndUpdate($reference, $paystack, $db);
            $rows = $db->adminSelect('orders', [
                'select'=>'id,customer_id,payment_status,order_number',
                'payment_reference'=>'eq.'.$reference,'limit'=>1,
            ]);
            $order = $rows[0] ?? null;
            if (!$order || ($order['payment_status'] ?? '') !== 'paid') {
                return redirect()->route('account')->withErrors(['payment'=>'Payment confirmation is still processing. Please refresh your orders shortly.']);
            }

            $userId = (string) session('supabase.user.id', '');
            if ($userId !== '' && hash_equals((string)$order['customer_id'], $userId)) {
                return redirect()->route('orders.show', $order['id'])->with('status', 'Payment successful. Order '.$order['order_number'].' confirmed.');
            }
            if ($userId !== '') {
                return redirect()->route('account')->withErrors(['payment'=>'This payment belongs to a different Veyora account. Sign out and sign in with the account used at checkout to view the order.']);
            }

            session(['url.intended'=>route('orders.show', $order['id'])]);
            return redirect()->route('login')->with('status', 'Payment successful. Sign in to view your confirmed order.');
        } catch (\\Throwable $e) {
            report($e);
            return redirect()->route('account')->withErrors(['payment'=>'We received your payment return but could not finish confirming the order. Contact support with your Paystack reference.']);
        }
    }

    public function webhook(Request $request, PaymentGatewayInterface $paystack, SupabaseData $db): JsonResponse
    {
        if (!$paystack->validWebhookSignature($request->getContent(), $request->header('x-paystack-signature'))) return response()->json(['message'=>'Invalid signature.'], 401);
        $event = $request->json()->all();
        if (($event['event'] ?? '') !== 'charge.success') return response()->json(['received'=>true]);
        $reference = (string) data_get($event, 'data.reference', '');
        if ($reference === '') return response()->json(['message'=>'Missing reference.'], 422);
        try { $this->verifyAndUpdate($reference, $paystack, $db); return response()->json(['received'=>true]); }
        catch (\\Throwable $e) { report($e); return response()->json(['message'=>'Payment could not be verified.'], 422); }
    }

    private function verifyAndUpdate(string $reference, PaymentGatewayInterface $paystack, SupabaseData $db): void
    {
        $rows = $db->adminSelect('orders', ['select'=>'id,total,payment_status,payment_reference','payment_reference'=>'eq.'.$reference,'limit'=>1]);
        $order = $rows[0] ?? null;
        if (!$order) throw new RuntimeException('We could not find an order for this payment reference.');
        if (($order['payment_status'] ?? '') === 'paid') return;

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
}
