@extends('layout')
@section('title','Become a seller — Veyora Market')
@section('content')
<div class="mx-auto max-w-3xl py-6">
    <a href="{{ route('account') }}" class="text-sm font-bold text-emerald-800">← My account</a>
    <div class="mt-5 rounded-3xl bg-emerald-950 p-6 text-white sm:p-8">
        <p class="text-xs font-black uppercase tracking-[.2em] text-emerald-200">Sell on Veyora</p>
        <h1 class="mt-3 text-3xl font-black sm:text-4xl">Bring your products to a wider market.</h1>
        <p class="mt-3 max-w-2xl text-sm leading-6 text-emerald-100">Apply to become a Veyora seller. Our team will review your details and documents. You can access the Seller Hub and choose a membership plan after approval.</p>
    </div>

    @php($status = $application['verification_status'] ?? null)
    @if($status)
    <div class="mt-5 rounded-2xl border border-slate-200 bg-white p-4">
        <p class="text-sm font-bold">Application status: <span class="capitalize">{{ $status }}</span></p>
        @if($status === 'pending')
            <p class="mt-1 text-sm text-slate-600">Your application is with the Veyora team. You can update your details while it is pending; changes will send it back for review.</p>
        @elseif($status === 'rejected')
            <p class="mt-1 text-sm text-slate-600">Your previous application was not approved. Review the note below, update your details and submit again.</p>
        @endif
        @if(!empty($application['verification_notes']))
            <p class="mt-2 rounded-xl bg-slate-50 p-3 text-sm text-slate-700"><strong>Review note:</strong> {{ $application['verification_notes'] }}</p>
        @endif
    </div>
    @endif

    <form method="POST" enctype="multipart/form-data" action="{{ route('seller.application.submit') }}" class="mt-5 space-y-5 rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        @csrf
        <div>
            <h2 class="text-xl font-black">Your seller details</h2>
            <p class="mt-1 text-sm text-slate-500">Use accurate information. Your documents are stored privately and are only available to authorized Veyora administrators.</p>
        </div>
        @php($accountType = old('account_type', $application['account_type'] ?? 'individual'))
        <label class="block text-sm font-semibold">Seller account type
            <select name="account_type" required class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">
                <option value="individual" @selected($accountType==='individual')>Individual seller</option>
                <option value="business" @selected($accountType==='business')>Registered business</option>
            </select>
        </label>
        <label class="block text-sm font-semibold">Full legal name
            <input name="legal_name" required maxlength="180" value="{{ old('legal_name',$application['legal_name'] ?? session('supabase.profile.full_name','')) }}" autocomplete="name" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">
        </label>
        <label class="block text-sm font-semibold">Store / business name <span class="font-normal text-slate-400">(optional for individuals)</span>
            <input name="business_name" maxlength="180" value="{{ old('business_name',$application['business_name'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">
        </label>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm font-semibold">Seller market
                <select name="supplier_type" required class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">
                    <option value="local" @selected(old('supplier_type',$application['supplier_type'] ?? 'local')==='local')>Nigerian supplier</option>
                    <option value="international" @selected(old('supplier_type',$application['supplier_type'] ?? '')==='international')>International supplier</option>
                </select>
            </label>
            <label class="block text-sm font-semibold">Country
                <input name="country" required maxlength="100" value="{{ old('country',$application['country'] ?? 'Nigeria') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">
            </label>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm font-semibold">Business email <span class="font-normal text-slate-400">(optional)</span>
                <input type="email" name="business_email" value="{{ old('business_email',$application['business_email'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">
            </label>
            <label class="block text-sm font-semibold">Phone / WhatsApp
                <input name="phone" required maxlength="30" value="{{ old('phone',$application['phone'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">
            </label>
        </div>
        <label class="block text-sm font-semibold">Business / operating address
            <textarea name="business_address" required maxlength="500" rows="3" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">{{ old('business_address',$application['business_address'] ?? '') }}</textarea>
        </label>
        <label class="block text-sm font-semibold">Business registration number <span class="font-normal text-slate-400">(registered businesses)</span>
            <input name="business_registration_number" maxlength="100" value="{{ old('business_registration_number',$application['business_registration_number'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">
        </label>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm font-semibold">Identity document <span class="text-rose-700">(required)</span>
                <input type="file" name="identity_document" accept=".jpg,.jpeg,.png,.pdf" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-3 text-sm">
                <span class="mt-1 block text-xs font-normal text-slate-500">{{ !empty($application['identity_document_path']) ? 'A document is already on file. Upload only to replace it.' : 'PDF, JPG or PNG · Maximum 5 MB' }}</span>
            </label>
            <label class="block text-sm font-semibold">Business registration document <span class="font-normal text-slate-400">(business accounts)</span>
                <input type="file" name="business_document" accept=".jpg,.jpeg,.png,.pdf" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-3 text-sm">
                <span class="mt-1 block text-xs font-normal text-slate-500">{{ !empty($application['business_document_path']) ? 'A document is already on file. Upload only to replace it.' : 'PDF, JPG or PNG · Maximum 5 MB' }}</span>
            </label>
        </div>
        <div class="rounded-xl bg-amber-50 p-4 text-sm leading-6 text-amber-900">Submitting this form does not automatically make your account a seller. Veyora must review and approve your application first.</div>
        <button class="rounded-full bg-emerald-800 px-7 py-3 font-bold text-white hover:bg-emerald-900">Submit seller application ↗</button>
    </form>
</div>
@endsection
