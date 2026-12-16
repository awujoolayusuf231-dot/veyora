@extends('layout')
@section('title','Subscription plans — Veyora admin')
@section('content')
<div class="mx-auto max-w-6xl">
<a href="{{ route('admin.dashboard') }}" class="text-sm font-bold text-emerald-800">← Admin overview</a>
<h1 class="mt-3 text-3xl font-black">Seller subscription plans</h1>
<p class="mt-2 text-sm text-slate-600">Configure prices, product limits and plan benefits. New prices are used for new checkouts. Existing paid periods remain unchanged.</p>
<div class="mt-6 grid gap-4 md:grid-cols-3">
@foreach($plans as $plan)
<form method="POST" action="{{ route('admin.subscription-plans.update',$plan['id']) }}" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5">
@csrf @method('PATCH')
<div class="flex items-center justify-between"><h2 class="text-lg font-black">{{ $plan['name'] }}</h2><span class="text-xs font-bold uppercase text-slate-500">{{ $plan['code'] }}</span></div>
<label class="block text-sm font-semibold">Plan name<input name="name" value="{{ $plan['name'] }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
<label class="block text-sm font-semibold">Description<textarea name="description" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">{{ $plan['description'] }}</textarea></label>
<label class="block text-sm font-semibold">Monthly price (NGN)<input type="number" name="amount_ngn" min="100" step="100" value="{{ $plan['amount_ngn'] }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
<label class="block text-sm font-semibold">Product listing limit<input type="number" name="product_limit" min="1" value="{{ $plan['product_limit'] }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
<label class="block text-sm font-semibold">Featured product slots<input type="number" name="featured_products" min="0" value="{{ $plan['featured_products'] }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="analytics_enabled" value="1" @checked($plan['analytics_enabled'])> Store analytics</label>
<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="priority_support" value="1" @checked($plan['priority_support'])> Priority support</label>
<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="active" value="1" @checked($plan['active'])> Available for purchase</label>
<label class="block text-sm font-semibold">Display order<input type="number" name="sort_order" min="0" value="{{ $plan['sort_order'] }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
<button class="w-full rounded-full bg-emerald-700 px-4 py-3 font-bold text-white">Save {{ $plan['code'] }} plan</button>
</form>
@endforeach
</div>
<section class="mt-9 rounded-2xl border border-slate-200 bg-white p-5">
<h2 class="text-xl font-black">Recent seller subscriptions</h2>
<div class="mt-4 overflow-x-auto"><table class="w-full min-w-[700px] text-left text-sm"><thead><tr class="border-b text-xs uppercase text-slate-500"><th class="py-3">Seller ID</th><th>Plan</th><th>Status</th><th>Amount</th><th>Period ends</th><th>Auto-renew</th></tr></thead><tbody>
@forelse($subscriptions as $subscription)
<tr class="border-b border-slate-100"><td class="py-3 font-mono text-xs">{{ $subscription['supplier_id'] }}</td><td>{{ collect($plans)->firstWhere('id',$subscription['plan_id'])['name'] ?? 'Plan' }}</td><td>{{ ucfirst($subscription['status']) }}</td><td>₦{{ number_format((float)$subscription['amount_ngn'],2) }}</td><td>{{ !empty($subscription['current_period_end']) ? \Illuminate\Support\Carbon::parse($subscription['current_period_end'])->format('d M Y') : '—' }}</td><td>{{ !empty($subscription['auto_renew']) ? 'Yes' : 'No' }}</td></tr>
@empty<tr><td colspan="6" class="py-6 text-center text-slate-500">No seller subscriptions yet.</td></tr>@endforelse
</tbody></table></div>
</section>
</div>
@endsection
