@extends('layout')
@section('title','Seller verification profile')
@section('content')
<div class="mx-auto max-w-3xl">
<a href="{{ route('supplier.dashboard') }}" class="text-sm font-bold text-emerald-800">← Supplier hub</a>
<h1 class="mt-4 text-3xl font-black">Seller identity & verification</h1>
<p class="mt-2 text-slate-500">Choose your seller account type and provide the details needed for marketplace review. Your documents are stored privately and are not shown publicly.</p>
@php($accountType = old('account_type', $profile['account_type'] ?? 'business'))
<form method="POST" enctype="multipart/form-data" action="{{ route('supplier.profile.save') }}" class="mt-7 space-y-5 rounded-2xl bg-white p-6">
@csrf
<div class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
<strong>Verification status: {{ ucfirst($profile['verification_status'] ?? 'pending') }}</strong>
<p class="mt-1">Editing your submitted details sends the profile back for review. Product publishing remains subject to marketplace approval.</p>
</div>
<label class="block text-sm font-semibold">Seller account type
<select name="account_type" required class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">
<option value="individual" @selected($accountType==='individual')>Individual seller</option>
<option value="business" @selected($accountType==='business')>Registered business</option>
</select></label>
<label class="block text-sm font-semibold">Full legal name<input name="legal_name" required value="{{ old('legal_name',$profile['legal_name'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" autocomplete="name"></label>
<label class="block text-sm font-semibold">Store / business name <span class="font-normal text-slate-400">(optional for individuals)</span><input name="business_name" value="{{ old('business_name',$profile['business_name'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
<div class="grid gap-4 sm:grid-cols-2">
<label class="block text-sm font-semibold">Supplier market
<select name="supplier_type" required class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"><option value="local" @selected(old('supplier_type',$profile['supplier_type'] ?? 'local')==='local')>Nigerian supplier</option><option value="international" @selected(old('supplier_type',$profile['supplier_type'] ?? '')==='international')>International supplier</option></select></label>
<label class="block text-sm font-semibold">Country<input name="country" required value="{{ old('country',$profile['country'] ?? 'Nigeria') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
</div>
<div class="grid gap-4 sm:grid-cols-2">
<label class="block text-sm font-semibold">Business email<input type="email" name="business_email" value="{{ old('business_email',$profile['business_email'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
<label class="block text-sm font-semibold">Phone / WhatsApp<input name="phone" required value="{{ old('phone',$profile['phone'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
</div>
<label class="block text-sm font-semibold">Business / operating address<textarea name="business_address" required rows="3" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">{{ old('business_address',$profile['business_address'] ?? '') }}</textarea></label>
<label class="block text-sm font-semibold">Business registration number <span class="font-normal text-slate-400">(registered businesses)</span><input name="business_registration_number" value="{{ old('business_registration_number',$profile['business_registration_number'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
<div class="grid gap-4 sm:grid-cols-2">
<label class="block text-sm font-semibold">Identity document <span class="font-normal text-slate-400">(required)</span><input type="file" name="identity_document" accept=".jpg,.jpeg,.png,.pdf" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-3 text-sm"><span class="mt-1 block text-xs font-normal text-slate-500">{{ !empty($profile['identity_document_path']) ? 'A document is already on file. Upload only to replace it.' : 'PDF, JPG or PNG · Maximum 5 MB' }}</span></label>
<label class="block text-sm font-semibold">Business registration document <span class="font-normal text-slate-400">(business accounts)</span><input type="file" name="business_document" accept=".jpg,.jpeg,.png,.pdf" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-3 text-sm"><span class="mt-1 block text-xs font-normal text-slate-500">{{ !empty($profile['business_document_path']) ? 'A document is already on file. Upload only to replace it.' : 'PDF, JPG or PNG · Maximum 5 MB' }}</span></label>
</div>
<button class="rounded-full bg-emerald-700 px-7 py-3 font-bold text-white">Submit for verification</button>
</form></div>
@endsection
