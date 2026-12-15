<?php
namespace App\Http\Controllers;
use App\Services\Paystack;
use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;
class PaystackController extends Controller
{
    public function callback(Request $request, Paystack $paystack, SupabaseData $db): RedirectResponse
    {
        $reference = (string) $request->query('reference', '');
        if ($reference === '') return redirect()->route('home')->withErrors(['payment'=>'Payment reference was not provided.']);
        try {
            $this->verifyAndUpdate($reference, $paystack, $db);
            $orders = $db->select('orders', ['select'=>'id','payment_reference'=>'eq.'.$reference,'limit'=>1], session('supabase.access_token'));
            if ($orders) return redirect()->route('orders.show', $orders[0]['id'])->with('status', 'Payment verification completed.');
            return redirect()->route('account')->with('status', 'Payment verification completed. Check your orders.');
        } catch (RuntimeException $e) { return redirect()->route('account')->withErrors(['payment'=>$e->getMessage()]); }
    }
    public function webhook(Request $request, Paystack $paystack, SupabaseData $db): JsonResponse
    {
        if (!$paystack->validWebhookSignature($request->getContent(), $request->header('x-paystack-signature'))) return response()->json(['message'=>'Invalid signature.'], 401);
        $event = $request->json()->all();
        if (($event['event'] ?? '') !== 'charge.success') return response()->json(['received'=>true]);
        $reference = (string) data_get($event, 'data.reference', '');
        if ($reference === '') return response()->json(['message'=>'Missing reference.'], 422);
        try { $this->verifyAndUpdate($reference, $paystack, $db); return response()->json(['received'=>true]); }
        catch (RuntimeException $e) { report($e); return response()->json(['message'=>'Payment could not be verified.'], 422); }
    }
    private function verifyAndUpdate(string $reference, Paystack $paystack, SupabaseData $db): void
    {
        $orders = $db->adminSelect('orders', ['select'=>'id,total,currency,payment_status,payment_reference','payment_reference'=>'eq.'.$reference,'limit'=>1]);
        $order = $orders[0] ?? null;
        if (!$order) throw new RuntimeException('We could not find an order for this payment reference.');
        $transaction = $paystack->verify($reference);
        $expectedKobo = (int) round(((float)$order['total']) * 100);
        $verified = ($transaction['status'] ?? '') === 'success'
            && strtoupper((string)($transaction['currency'] ?? '')) === 'NGN'
            && (int)($transaction['amount'] ?? 0) === $expectedKobo
            && (string)($transaction['reference'] ?? '') === $reference;
        if (!$verified) {
            $db->adminUpdate('orders', ['id'=>'eq.'.$order['id']], ['payment_status'=>'failed']);
            throw new RuntimeException('Paystack did not confirm the expected amount and currency. Your order has not been marked as paid.');
        }
        if (($order['payment_status'] ?? '') !== 'paid') {
            $result = $db->adminRpc('confirm_paid_order_and_deduct_stock', ['p_order_id' => $order['id']]);
            if (($result['success'] ?? false) !== true) throw new RuntimeException('Payment was verified, but order inventory confirmation needs administrator review.');
        }
    }
}
