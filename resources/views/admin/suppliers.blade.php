@extends('layout')
@section('title','Seller verification')
@section('content')
<div><a href="{{ route('admin.dashboard') }}" class="text-sm font-bold text-emerald-800">← Admin overview</a><h1 class="mt-2 text-3xl font-black">Seller verification</h1><p class="mt-1 text-sm text-slate-500">Review seller classification, identity documents and business registration before approving marketplace access.</p></div>
<div class="mt-6 space-y-4">
@forelse($suppliers as $supplier)
<article class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
<div class="flex flex-col gap-4">
<div class="flex flex-wrap items-center gap-2"><h2 class="font-black">{{ $supplier['business_name'] ?? 'Seller profile' }}</h2><span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold">{{ ucfirst($supplier['verification_status'] ?? 'pending') }}</span><span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-900">{{ ucfirst($supplier['account_type'] ?? 'business') }}</span></div>
<div class="grid gap-2 text-sm text-slate-600 sm:grid-cols-2">
<p><strong>Legal name:</strong> {{ $supplier['legal_name'] ?? 'Not provided' }}</p>
<p><strong>Seller market:</strong> {{ ucfirst($supplier['supplier_type'] ?? 'local') }} · {{ $supplier['country'] ?? 'Country not provided' }}</p>
<p><strong>Email:</strong> {{ $supplier['business_email'] ?: 'No email' }}</p>
<p><strong>Phone:</strong> {{ $supplier['phone'] ?? 'Not provided' }}</p>
<p><strong>Registration number:</strong> {{ $supplier['business_registration_number'] ?? 'Not supplied' }}</p>
<p><strong>Submitted:</strong> {{ !empty($supplier['verification_submitted_at']) ? \Illuminate\Support\Carbon::parse($supplier['verification_submitted_at'])->format('d M Y, H:i') : 'Not recorded' }}</p>
<p class="sm:col-span-2"><strong>Address:</strong> {{ $supplier['business_address'] ?? 'Not provided' }}</p>
</div>
<div class="flex flex-wrap gap-3 text-sm font-bold">
@if(!empty($supplier['identity_document_path']))<a class="text-emerald-800 underline" href="{{ route('admin.suppliers.documents',[$supplier['id'],'identity']) }}">View identity document ↗</a>@else<span class="text-rose-700">Identity document missing</span>@endif
@if(($supplier['account_type'] ?? 'business')==='business')
@if(!empty($supplier['business_document_path']))<a class="text-emerald-800 underline" href="{{ route('admin.suppliers.documents',[$supplier['id'],'business']) }}">View business document ↗</a>@else<span class="text-rose-700">Business document missing</span>@endif
@endif
</div>
@if(!empty($supplier['verification_notes']))<p class="rounded-xl bg-slate-50 p-3 text-sm text-slate-600"><strong>Previous review note:</strong> {{ $supplier['verification_notes'] }}</p>@endif
<form method="POST" action="{{ route('admin.suppliers.update',$supplier['id']) }}" class="grid gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-[180px_1fr_auto]">
@csrf @method('PATCH')
<select name="verification_status" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
<option value="pending" @selected(($supplier['verification_status'] ?? 'pending')==='pending')>Pending</option>
<option value="verified" @selected(($supplier['verification_status'] ?? '')==='verified')>Verified</option>
<option value="rejected" @selected(($supplier['verification_status'] ?? '')==='rejected')>Rejected</option>
</select>
<input name="verification_notes" maxlength="2000" value="{{ old('verification_notes',$supplier['verification_notes'] ?? '') }}" placeholder="Review note or reason for rejection" class="min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
<button class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white">Save decision</button>
</form>
</div></article>
@empty
<div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">No seller profiles submitted yet.</div>
@endforelse
</div>
@endsection
