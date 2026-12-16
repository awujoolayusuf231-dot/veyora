<?php

namespace App\Http\Controllers;

use App\Services\Paystack;
use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Str;
use RuntimeException;

class SellerSubscriptionController extends Controller
{
    private function supplierId(): string { return (string) session('supabase.user.id'); }
    private function token(): string { return (string) session('supabase.access_token'); }

    public function index(SupabaseData $db): View
    {
        $id = $this->supplierId();
        $plans = $db->adminSelect('seller_subscription_plans', ['select'=>'*','active'=>'eq.true','order'=>'sort_order.asc']);
        $subscriptions = $db->adminSelect('seller_subscriptions', ['select'=>'*','supplier_id'=>'eq.'.$id,'order'=>'created_at.desc','limit'=>10]);
        foreach ($subscriptions as $subscription) {
            $expiry = !empty($subscription['grace_until'])
                ? \Illuminate\Support\Carbon::parse($subscription['grace_until'])
                : (!empty($subscription['current_period_end']) ? \Illuminate\Support\Carbon::parse($subscription['current_period_end']) : null);
            // Keep Paystack renewal enabled until its remote subscription is actually disabled.
            if (in_array($subscription['status'] ?? '', ['active','past_due'], true)
                && empty($subscription['auto_renew']) && $expiry && now()->greaterThan($expiry)) {
                $db->adminUpdate('seller_subscriptions', ['id'=>'eq.'.$subscription['id']], ['status'=>'expired','updated_at'=>now()->toIso8601String()]);
            }
            if (($subscription['status'] ?? '') === 'past_due'
                && !empty($subscription['grace_until'])
                && now()->greaterThan(\Illuminate\Support\Carbon::parse($subscription['grace_until']))) {
                $db->adminUpdate('seller_subscriptions', ['id'=>'eq.'.$subscription['id']], ['status'=>'expired','updated_at'=>now()->toIso8601String()]);
            }
        }
        $subscriptions = $db->adminSelect('seller_subscriptions', ['select'=>'*','supplier_id'=>'eq.'.$id,'order'=>'created_at.desc','limit'=>10]);
        $payments = $db->adminSelect('seller_subscription_payments', ['select'=>'*','supplier_id'=>'eq.'.$id,'order'=>'created_at.desc','limit'=>20]);
        $profile = $db->select('supplier_profiles', ['select'=>'verification_status','id'=>'eq.'.$id,'limit'=>1], $this->token());
        $verificationStatus = $profile[0]['verification_status'] ?? 'pending';
        $current = collect($subscriptions)->first(fn($s)=>in_array($s['status'] ?? '', ['active','past_due','expired'], true) && ((!empty($s['current_period_end']) && \Illuminate\Support\Carbon::parse($s['current_period_end'])->isFuture()) || (!empty($s['grace_until']) && \Illuminate\Support\Carbon::parse($s['grace_until'])->isFuture()) || !empty($s['auto_renew'])));
        return view('supplier.subscription', compact('plans','subscriptions','payments','current','verificationStatus'));
    }

    public function checkout(Request $request, SupabaseData $db, Paystack $paystack): RedirectResponse
    {
        $data = $request->validate(['plan_id'=>'required|uuid']);
        $supplierId = $this->supplierId();
        try {
            $profiles = $db->select('supplier_profiles', ['select'=>'verification_status','id'=>'eq.'.$supplierId,'limit'=>1], $this->token());
            if (($profiles[0]['verification_status'] ?? '') !== 'verified') {
                return back()->withErrors(['subscription'=>'Your seller identity must be verified before you can activate a paid plan.']);
            }
            $existingActive = $db->adminSelect('seller_subscriptions', [
                'select'=>'id,current_period_end,grace_until',
                'supplier_id'=>'eq.'.$supplierId,
                'status'=>'in.(active,past_due)',
                'order'=>'created_at.desc',
                'limit'=>10,
            ]);
            $existingActive = array_filter($existingActive, fn($item) =>
                (!empty($item['current_period_end']) && \Illuminate\Support\Carbon::parse($item['current_period_end'])->isFuture())
                || (!empty($item['grace_until']) && \Illuminate\Support\Carbon::parse($item['grace_until'])->isFuture())
            );
            if ($existingActive) {
                return back()->withErrors(['subscription'=>'You already have a paid membership period. You can choose another plan after it expires; stop automatic renewal from your membership page if you do not want another charge.']);
            }
            $pending = $db->adminSelect('seller_subscriptions', [
                'select'=>'id',
                'supplier_id'=>'eq.'.$supplierId,
                'status'=>'eq.pending',
                'limit'=>1,
            ]);
            if ($pending) {
                return back()->withErrors(['subscription'=>'You already have a subscription payment in progress. Complete that Paystack checkout or contact support before starting another plan.']);
            }
            $staleRenewals = $db->adminSelect('seller_subscriptions', [
                'select'=>'id,paystack_subscription_code,paystack_email_token',
                'supplier_id'=>'eq.'.$supplierId,
                'status'=>'in.(active,past_due,expired)',
                'auto_renew'=>'eq.true',
                'order'=>'created_at.desc',
                'limit'=>10,
            ]);
            foreach ($staleRenewals as $stale) {
                if (empty($stale['paystack_subscription_code']) || empty($stale['paystack_email_token'])) {
                    return back()->withErrors(['subscription'=>'An older recurring subscription still needs cancellation. Contact Veyora support before starting another plan.']);
                }
                $paystack->disableSubscription((string)$stale['paystack_subscription_code'], (string)$stale['paystack_email_token']);
                $db->adminUpdate('seller_subscriptions', ['id'=>'eq.'.$stale['id']], [
                    'auto_renew'=>false,'cancel_at_period_end'=>false,'status'=>'expired',
                    'updated_at'=>now()->toIso8601String(),
                ]);
            }

            // Expire only old local records whose paid period and grace window have ended.
            $expiredLocal = $db->adminSelect('seller_subscriptions', [
                'select'=>'id',
                'supplier_id'=>'eq.'.$supplierId,
                'status'=>'in.(active,past_due)',
                'auto_renew'=>'eq.false',
                'limit'=>20,
            ]);
            foreach ($expiredLocal as $oldSubscription) {
                $db->adminUpdate('seller_subscriptions', ['id'=>'eq.'.$oldSubscription['id']], [
                    'status'=>'expired','updated_at'=>now()->toIso8601String(),
                ]);
            }

            $plans = $db->adminSelect('seller_subscription_plans', ['select'=>'*','id'=>'eq.'.$data['plan_id'],'active'=>'eq.true','limit'=>1]);
            $plan = $plans[0] ?? null;
            abort_unless($plan, 404);

            $email = (string) session('supabase.user.email', '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return back()->withErrors(['subscription'=>'Your account email is missing or invalid. Sign in again or update your account email before subscribing.']);
            }

            $planCode = $plan['paystack_plan_code'] ?? null;
            if (!$planCode) {
                $remotePlan = $paystack->createOrRetrievePlan(
                    'Veyora '.$plan['name'].' Monthly',
                    (int) round(((float)$plan['amount_ngn']) * 100)
                );
                $planCode = $remotePlan['plan_code'];
                $db->adminUpdate('seller_subscription_plans', ['id'=>'eq.'.$plan['id']], ['paystack_plan_code'=>$planCode,'updated_at'=>now()->toIso8601String()]);
            }

            $subscriptionRows = $db->adminInsert('seller_subscriptions', [
                'supplier_id'=>$supplierId,
                'plan_id'=>$plan['id'],
                'status'=>'pending',
                'amount_ngn'=>(float)$plan['amount_ngn'],
                'currency'=>'NGN',
                'created_at'=>now()->toIso8601String(),
                'updated_at'=>now()->toIso8601String(),
            ]);
            $subscription = $subscriptionRows[0] ?? null;
            if (!$subscription || empty($subscription['id'])) throw new RuntimeException('Could not create your subscription record.');

            $reference = 'VEYORA-SUB-'.Str::upper(Str::random(18));
            $db->adminInsert('seller_subscription_payments', [
                'subscription_id'=>$subscription['id'],
                'supplier_id'=>$supplierId,
                'plan_id'=>$plan['id'],
                'paystack_reference'=>$reference,
                'amount_ngn'=>(float)$plan['amount_ngn'],
                'currency'=>'NGN',
                'status'=>'pending',
                'payment_kind'=>'initial',
            ]);

            $authorization = $paystack->initialize(
                $email,
                (int) round(((float)$plan['amount_ngn']) * 100),
                $reference,
                ['type'=>'seller_subscription','supplier_id'=>$supplierId,'subscription_id'=>$subscription['id'],'plan_id'=>$plan['id'],'plan_code'=>$planCode,'callback_url'=>route('payments.paystack.subscription-callback')]
            );
            return redirect()->away($authorization['authorization_url']);
        } catch (RuntimeException $e) {
            report($e);
            return back()->withErrors(['subscription'=>$e->getMessage()]);
        }
    }

    public function callback(Request $request, SupabaseData $db, Paystack $paystack): RedirectResponse
    {
        $reference = (string)($request->query('reference') ?: $request->query('trxref',''));
        if ($reference === '') return redirect()->route('supplier.subscription')->withErrors(['subscription'=>'We could not identify this subscription payment.']);
        try {
            $this->completeInitialPayment($reference, $db, $paystack);
            $rows = $db->adminSelect('seller_subscription_payments', ['select'=>'supplier_id,status','paystack_reference'=>'eq.'.$reference,'limit'=>1]);
            $payment = $rows[0] ?? null;
            if (!$payment || ($payment['status'] ?? '') !== 'success') {
                return redirect()->route('supplier.subscription')->withErrors(['subscription'=>'Paystack has not confirmed this subscription payment yet.']);
            }
            if ((string)$payment['supplier_id'] !== $this->supplierId()) {
                return redirect()->route('login')->withErrors(['subscription'=>'Sign in with the seller account that started this subscription payment.']);
            }
            return redirect()->route('supplier.subscription')->with('status','Your Veyora subscription payment is confirmed.');
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('supplier.subscription')->withErrors(['subscription'=>'We received your payment return but could not confirm it. Please refresh your subscription page or contact support with reference '.$reference.'.']);
        }
    }

    public function completeInitialPayment(string $reference, SupabaseData $db, Paystack $paystack): void
    {
        $payments = $db->adminSelect('seller_subscription_payments', ['select'=>'*','paystack_reference'=>'eq.'.$reference,'limit'=>1]);
        $payment = $payments[0] ?? null;
        if (!$payment) throw new RuntimeException('Subscription payment reference was not found.');
        if (($payment['status'] ?? '') === 'success') return;

        $transactions = $paystack->verify($reference);
        $expectedKobo = (int)round(((float)$payment['amount_ngn'])*100);
        if (($transactions['status'] ?? '') !== 'success'
            || strtoupper((string)($transactions['currency'] ?? '')) !== 'NGN'
            || (int)($transactions['amount'] ?? 0) !== $expectedKobo
            || (string)($transactions['reference'] ?? '') !== $reference) {
            if (($transactions['status'] ?? '') === 'failed') {
                $db->adminRpc('fail_seller_subscription_payment', ['p_reference'=>$reference,'p_provider_response'=>$transactions]);
            }
            throw new RuntimeException('Paystack has not verified the exact NGN subscription amount.');
        }

        $claim = $db->adminRpc('claim_seller_subscription_payment_processing', ['p_reference'=>$reference]);
        if (($claim['claimed'] ?? false) !== true) {
            if (($claim['already_processed'] ?? false) === true) return;
            throw new RuntimeException('Subscription activation is already being processed. Please refresh in a moment.');
        }

        $subscriptions = $db->adminSelect('seller_subscriptions', ['select'=>'*','id'=>'eq.'.$payment['subscription_id'],'limit'=>1]);
        $subscription = $subscriptions[0] ?? null;
        if (!$subscription) throw new RuntimeException('Seller subscription record was not found.');
        $plans = $db->adminSelect('seller_subscription_plans', ['select'=>'*','id'=>'eq.'.$payment['plan_id'],'limit'=>1]);
        $plan = $plans[0] ?? null;
        if (!$plan) throw new RuntimeException('Subscription plan was not found.');

        $customerCode = data_get($transactions,'customer.customer_code');
        $authorizationCode = data_get($transactions,'authorization.authorization_code');
        $recurringCode = null;
        $emailToken = null;
        if ($customerCode && $authorizationCode && data_get($transactions,'authorization.reusable') === true && !empty($plan['paystack_plan_code'])) {
            try {
                $recurring = $paystack->createSubscription((string)$customerCode,(string)$plan['paystack_plan_code'],(string)$authorizationCode);
                $recurringCode = $recurring['subscription_code'] ?? null;
                $emailToken = $recurring['email_token'] ?? null;
            } catch (\Throwable $e) {
                // The first paid month remains valid. The seller can still renew manually.
                report($e);
            }
        }

        $providerSummary = array_intersect_key($transactions, array_flip([
            'id','status','reference','amount','currency','channel','paid_at','gateway_response','fees',
        ]));
        $result = $db->adminRpc('confirm_seller_subscription_payment', [
            'p_reference'=>$reference,
            'p_customer_code'=>$customerCode,
            'p_subscription_code'=>$recurringCode,
            'p_email_token'=>$emailToken,
            'p_provider_response'=>$providerSummary,
        ]);
        if (($result['success'] ?? false) !== true) throw new RuntimeException($result['message'] ?? 'Could not activate the seller subscription.');
        app(\App\Services\NotificationService::class)->notify((string)$payment['supplier_id'], 'Seller membership activated', 'Your '.$plan['name'].' membership payment has been confirmed. You can manage your plan and billing from your seller dashboard.', 'supplier', route('supplier.subscription'), 'seller-subscription-payment:'.$reference);
    }

    public function handleRenewalEvent(array $event, SupabaseData $db): bool
    {
        $name = (string)($event['event'] ?? '');
        $data = $event['data'] ?? [];
        $subscriptionCode = (string)(data_get($data,'subscription.subscription_code') ?? data_get($data,'subscription_code') ?? '');
        if ($subscriptionCode === '') return false;

        $rows = $db->adminSelect('seller_subscriptions', ['select'=>'id,supplier_id,amount_ngn,current_period_end','paystack_subscription_code'=>'eq.'.$subscriptionCode,'limit'=>1]);
        $subscription = $rows[0] ?? null;
        if (!$subscription) return false;

        if ($name === 'subscription.not_renew') {
            $db->adminUpdate('seller_subscriptions', ['id'=>'eq.'.$subscription['id']], [
                'auto_renew'=>false,'cancel_at_period_end'=>true,'updated_at'=>now()->toIso8601String(),
            ]);
            return true;
        }
        if ($name === 'subscription.disable') {
            $stillPaid = !empty($subscription['current_period_end']) && \Illuminate\Support\Carbon::parse($subscription['current_period_end'])->isFuture();
            $db->adminUpdate('seller_subscriptions', ['id'=>'eq.'.$subscription['id']], [
                'auto_renew'=>false,'cancel_at_period_end'=>false,
                'status'=>$stillPaid ? 'active' : 'cancelled',
                'updated_at'=>now()->toIso8601String(),
            ]);
            return true;
        }

        $reference = (string)(data_get($data,'reference') ?: data_get($data,'transaction.reference') ?: '');
        if ($reference === '' && $name === 'invoice.payment_failed') {
            $invoiceCode = (string)data_get($data,'invoice_code','');
            if ($invoiceCode !== '') $reference = 'PAYSTACK-INV-'.$invoiceCode;
        }
        if ($reference === '') return false;

        // Paystack webhook data can include reusable authorization codes and email tokens.
        // Persist only non-sensitive payment facts in the audit JSON.
        $response = array_intersect_key($data, array_flip([
            'id','status','reference','invoice_code','amount','currency','channel','paid_at',
            'gateway_response','fees','domain','ip_address','log',
        ]));
        $response['event'] = $name;
        $response['subscription_code'] = $subscriptionCode;
        $response['reference'] = $reference;

        if ($name === 'invoice.update' && !in_array(strtolower((string)($data['status'] ?? '')), ['success','paid'], true)) return true;

        if (in_array($name, ['invoice.update','charge.success'], true)) {
            $currency = strtoupper((string)(data_get($data,'currency') ?: data_get($data,'transaction.currency') ?: 'NGN'));
            if ($currency !== 'NGN') return false;
            $amount = ((int)(data_get($data,'amount') ?? data_get($data,'transaction.amount') ?? 0))/100;
            $result = $db->adminRpc('confirm_seller_subscription_renewal', [
                'p_subscription_code'=>$subscriptionCode,
                'p_reference'=>$reference,
                'p_amount_ngn'=>$amount,
                'p_provider_response'=>$response,
            ]);
            if (($result['success'] ?? false) === true) {
                if (!empty($subscription['supplier_id'])) app(\App\Services\NotificationService::class)->notify((string)$subscription['supplier_id'], 'Seller membership renewed', 'Your recurring Veyora seller membership payment has been confirmed.', 'supplier', route('supplier.subscription'), 'seller-renewal:'.$subscription['id'].':'.$reference);
                return true;
            }
            return false;
        }
        if ($name === 'invoice.payment_failed') {
            $result = $db->adminRpc('fail_seller_subscription_renewal', [
                'p_subscription_code'=>$subscriptionCode,
                'p_reference'=>$reference,
                'p_provider_response'=>$response,
            ]);
            if (($result['success'] ?? false) === true) {
                if (!empty($subscription['supplier_id'])) app(\App\Services\NotificationService::class)->notify((string)$subscription['supplier_id'], 'Seller membership payment needs attention', 'We could not confirm your latest recurring membership payment. Please review your billing page.', 'supplier', route('supplier.subscription'), 'seller-renewal-failed:'.$subscription['id'].':'.$reference);
                return true;
            }
            return false;
        }
        return false;
    }

    public function receipt(string $id, SupabaseData $db): View
    {
        $payments = $db->adminSelect('seller_subscription_payments', [
            'select'=>'*','id'=>'eq.'.$id,'supplier_id'=>'eq.'.$this->supplierId(),'limit'=>1,
        ]);
        $payment = $payments[0] ?? null;
        abort_unless($payment,404);
        $plans = $db->adminSelect('seller_subscription_plans', ['select'=>'name,code','id'=>'eq.'.$payment['plan_id'],'limit'=>1]);
        $plan = $plans[0] ?? ['name'=>'Seller membership','code'=>''];
        return view('supplier.subscription-receipt', compact('payment','plan'));
    }

    public function cancel(Request $request, SupabaseData $db, Paystack $paystack): RedirectResponse
    {
        $id = $this->supplierId();
        try {
            $rows = $db->adminSelect('seller_subscriptions', ['select'=>'*','supplier_id'=>'eq.'.$id,'status'=>'in.(active,past_due,expired)','auto_renew'=>'eq.true','order'=>'created_at.desc','limit'=>1]);
            $subscription = $rows[0] ?? null;
            abort_unless($subscription,404);
            if (!empty($subscription['paystack_subscription_code'])) {
                if (empty($subscription['paystack_email_token'])) {
                    return back()->withErrors(['subscription'=>'Paystack did not return the cancellation token for this recurring plan. Contact Veyora support before the next billing date.']);
                }
                $paystack->disableSubscription((string)$subscription['paystack_subscription_code'],(string)$subscription['paystack_email_token']);
            }
            $periodStillPaid = !empty($subscription['current_period_end'])
                && \Illuminate\Support\Carbon::parse($subscription['current_period_end'])->isFuture();
            $db->adminUpdate('seller_subscriptions', ['id'=>'eq.'.$subscription['id']], [
                'auto_renew'=>false,
                'cancel_at_period_end'=>$periodStillPaid,
                'status'=>$periodStillPaid ? 'active' : 'expired',
                'updated_at'=>now()->toIso8601String(),
            ]);
            return back()->with('status','Automatic renewal has been stopped. Your paid access remains until the current period ends.');
        } catch (RuntimeException $e) {
            return back()->withErrors(['subscription'=>$e->getMessage()]);
        }
    }
}
