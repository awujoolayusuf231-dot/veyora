@extends('layout')
@section('title','Seller membership — Veyora Market')
@section('content')
<div class="mx-auto max-w-6xl">
<p class="eyebrow">VEYORA / SELLER MEMBERSHIP</p>
<h1 class="mt-2 text-3xl font-black">Plans that grow with your store.</h1>
<p class="mt-2 max-w-2xl text-slate-600">Choose a monthly plan for more product capacity and seller tools. All subscription charges are processed securely in Nigerian naira through Paystack.</p>
@if($verificationStatus !== 'verified')
<div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Your seller profile must be verified before you can activate a paid plan. <a class="font-bold underline" href="{{ route('supplier.profile') }}">Complete verification</a>.</div>
@endif
@if($current)
<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-5">
<div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-wider text-emerald-800">CURRENT MEMBERSHIP</p><h2 class="mt-1 text-xl font-black">{{ collect($plans)->firstWhere('id',$current['plan_id'])['name'] ?? 'Seller plan' }}</h2><p class="mt-1 text-sm text-emerald-900">₦{{ number_format((float)$current['amount_ngn'],2) }} / month · {{ ucfirst($current['status']) }}</p></div><div class="text-sm text-emerald-900">Paid access until <strong>{{ !empty($current['current_period_end']) ? \Illuminate\Support\Carbon::parse($current['current_period_end'])->format('d M Y') : 'payment confirmation' }}</strong><p class="mt-1">{{ !empty($current['auto_renew']) ? 'Automatic renewal enabled' : 'Automatic renewal not active' }}</p>
@if(!empty($current['auto_renew']) && !empty($current['current_period_end']) && \\Illuminate\\Support\\Carbon::parse($current['current_period_end'])->isPast())
<p class="mt-2 text-sm font-semibold text-amber-800">Your last paid period has ended. Your recurring Paystack authorization may still be active; stop renewal before choosing another plan.</p>
@endif
</div></div>
@if(!empty($current['auto_renew']))
<form method="POST" action="{{ route('supplier.subscription.cancel') }}" class="mt-4">@csrf<button class="rounded-full border border-emerald-800 px-4 py-2 text-sm font-bold text-emerald-900" onclick="return confirm('Stop automatic renewal? Your paid access remains until the current period ends.')">Stop automatic renewal</button></form>
@endif
</div>
@endif
<div class="mt-7 grid gap-5 md:grid-cols-3">
@foreach($plans as $plan)
<article class="flex flex-col rounded-2xl border {{ ($plan['code'] ?? '')==='growth' ? 'border-emerald-700 shadow-lg' : 'border-slate-200' }} bg-white p-5">
<div class="flex items-center justify-between"><h2 class="text-xl font-black">{{ $plan['name'] }}</h2>@if(($plan['code'] ?? '')==='growth')<span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-900">POPULAR</span>@endif</div>
<p class="mt-3"><strong class="text-3xl font-black">₦{{ number_format((float)$plan['amount_ngn'],0) }}</strong><span class="text-sm text-slate-500"> / month</span></p>
<p class="mt-3 min-h-12 text-sm text-slate-600">{{ $plan['description'] }}</p>
<ul class="my-5 flex-1 space-y-3 text-sm text-slate-700">
<li>✓ Up to {{ number_format((int)$plan['product_limit']) }} product listings</li>
<li>✓ {{ number_format((int)$plan['featured_products']) }} featured product slots</li>
<li>{{ $plan['analytics_enabled'] ? '✓' : '—' }} Store analytics</li>
<li>{{ $plan['priority_support'] ? '✓' : '—' }} Priority seller support</li>
<li>✓ Monthly billing in NGN</li>
</ul>
@if($verificationStatus==='verified')
<form method="POST" action="{{ route('supplier.subscription.checkout') }}">@csrf<input type="hidden" name="plan_id" value="{{ $plan['id'] }}"><button class="w-full rounded-full bg-emerald-700 px-5 py-3 font-bold text-white">Choose {{ $plan['name'] }}</button></form>
@else
<button disabled class="w-full cursor-not-allowed rounded-full bg-slate-200 px-5 py-3 font-bold text-slate-500">Verification required</button>
@endif
</article>
@endforeach
</div>
<section class="mt-9 rounded-2xl border border-slate-200 bg-white p-5">
<h2 class="text-xl font-black">Payment history</h2>
<div class="mt-4 overflow-x-auto"><table class="w-full min-w-[600px] text-left text-sm"><thead><tr class="border-b text-xs uppercase text-slate-500"><th class="py-3">Date</th><th>Reference</th><th>Amount</th><th>Type</th><th>Status</th></tr></thead><tbody>
@forelse($payments as $payment)<tr class="border-b border-slate-100"><td class="py-3">{{ \Illuminate\Support\Carbon::parse($payment['created_at'])->format('d M Y') }}</td><td class="font-mono text-xs">{{ $payment['paystack_reference'] }}</td><td>₦{{ number_format((float)$payment['amount_ngn'],2) }}</td><td>{{ ucfirst($payment['payment_kind']) }}</td><td>{{ ucfirst($payment['status']) }} · <a class="font-bold text-emerald-800 underline" href="{{ route('supplier.subscription.receipt',$payment['id']) }}">Receipt</a></td></tr>@empty<tr><td colspan="5" class="py-6 text-center text-slate-500">No subscription payments yet.</td></tr>@endforelse
</tbody></table></div>
</section>
</div>
@endsection
