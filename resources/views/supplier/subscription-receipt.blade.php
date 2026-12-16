@extends('layout')
@section('title','Subscription receipt — Veyora Market')
@section('content')
<div class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-7">
<div class="flex items-start justify-between gap-4"><div><p class="text-xs font-black tracking-widest text-emerald-800">VEYORA MARKET</p><h1 class="mt-2 text-2xl font-black">Subscription receipt</h1><p class="mt-1 text-sm text-slate-500">Seller membership billing record</p></div><button onclick="window.print()" class="rounded-full border border-slate-300 px-4 py-2 text-sm font-bold print:hidden">Print / Save PDF</button></div>
<div class="my-7 border-y border-dashed border-slate-300 py-5">
<div class="flex justify-between gap-4 py-2 text-sm"><span class="text-slate-500">Receipt reference</span><strong class="font-mono">{{ $payment['paystack_reference'] }}</strong></div>
<div class="flex justify-between gap-4 py-2 text-sm"><span class="text-slate-500">Plan</span><strong>{{ $plan['name'] }}</strong></div>
<div class="flex justify-between gap-4 py-2 text-sm"><span class="text-slate-500">Billing type</span><strong>{{ ucfirst($payment['payment_kind']) }}</strong></div>
<div class="flex justify-between gap-4 py-2 text-sm"><span class="text-slate-500">Date</span><strong>{{ \Illuminate\Support\Carbon::parse($payment['paid_at'] ?? $payment['created_at'])->format('d M Y, H:i') }}</strong></div>
<div class="flex justify-between gap-4 py-2 text-sm"><span class="text-slate-500">Payment status</span><strong>{{ strtoupper($payment['status']) }}</strong></div>
</div>
<div class="flex justify-between gap-4 text-lg"><span class="font-bold">Total paid</span><strong>₦{{ number_format((float)$payment['amount_ngn'],2) }}</strong></div>
<p class="mt-6 text-xs leading-6 text-slate-500">This receipt records a Veyora seller membership payment processed in NGN through Paystack. Keep the payment reference for support enquiries.</p>
<div class="mt-6 flex gap-3 print:hidden"><a href="{{ route('supplier.subscription') }}" class="rounded-full bg-emerald-700 px-5 py-3 text-sm font-bold text-white">Back to membership</a></div>
</div>
@endsection
