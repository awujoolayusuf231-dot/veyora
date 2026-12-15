@extends('layout')
@section('title','Inventory exceptions')
@section('content')
<div><a href="{{ route('admin.orders') }}" class="text-sm font-bold text-emerald-800">← Order operations</a><h1 class="mt-2 text-3xl font-black">Inventory exceptions</h1><p class="mt-1 text-sm text-slate-500">Paid orders that could not be fully deducted from stock because available inventory changed during checkout.</p></div>
<div class="mt-6 space-y-3">
@forelse($issues as $issue)
<article class="rounded-2xl border border-amber-200 bg-white p-4"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-black">{{ $issue['product_name'] }}</h2><span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">{{ ucfirst($issue['issue_status']) }}</span></div><p class="mt-2 text-sm text-slate-600">Requested: <strong>{{ $issue['requested_quantity'] }}</strong> · Available at payment: <strong>{{ $issue['available_quantity'] }}</strong></p><p class="mt-2 break-all text-xs text-slate-400">Order: {{ $issue['order_id'] }} · {{ \Illuminate\Support\Carbon::parse($issue['created_at'])->format('d M Y, H:i') }}</p><p class="mt-3 text-xs text-amber-800">Contact the customer and resolve the shortage before fulfilment. Do not mark this order shipped until the stock issue is resolved.</p></article>
@empty<div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">No inventory exceptions recorded.</div>@endforelse
</div>
@endsection
