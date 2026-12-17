@extends('layout')
@section('title',$product['name'])
@section('content')
@php
    $gallery = $product['gallery_images'] ?? [];
    $manualVariants = $product['manual_variants'] ?? [];
    if (is_string($manualVariants)) $manualVariants = json_decode($manualVariants, true) ?: [];
    $variants = $product['source_variant_data'] ?? [];
    if (is_string($variants)) $variants = json_decode($variants, true) ?: [];
@endphp
<div class="grid gap-6 md:gap-10 lg:grid-cols-2">
    <div>
        <div class="overflow-hidden rounded-2xl bg-white sm:rounded-3xl">
            @if(count($gallery))<img src="{{ $gallery[0] }}" alt="{{ $product['name'] }}" class="aspect-square w-full object-cover">
            @elseif(!empty($product['image_url']))<img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" class="aspect-square w-full object-cover">
            @else<div class="flex aspect-square items-center justify-center text-8xl text-slate-200">◇</div>@endif
        </div>
        @if(count($gallery) > 1)
        <div class="mt-3 grid grid-cols-4 gap-2 sm:grid-cols-5">@foreach(array_slice($gallery,1,8) as $image)<img src="{{ $image }}" alt="{{ $product['name'] }}" class="aspect-square w-full rounded-xl border border-slate-200 object-cover">@endforeach</div>
        @endif
    </div>
    <div class="py-1 sm:py-4">
        <a href="{{ route('products.index') }}" class="text-sm font-bold text-emerald-800">← Back to shop</a>
        <p class="mt-5 text-xs font-extrabold uppercase tracking-[.2em] text-emerald-700">Marketplace product</p>
        <h1 class="mt-3 text-2xl font-black tracking-tight sm:text-4xl">{{ $product['name'] }}</h1>
        @php($displayPrice = ($veyoraDisplayPrice)((float)$product['price'], (string)($product['currency'] ?? 'NGN')))
        <p class="mt-4 text-2xl font-black sm:mt-5 sm:text-3xl">{{ $displayPrice['symbol'] }}{{ number_format($displayPrice['amount'],2) }}</p>
        @if($displayPrice['converted'])<p class="mt-1 text-xs text-slate-500">Approximate display price only. Checkout, shipping, order amounts, and Paystack payments remain NGN-only.</p>@endif
        <p class="mt-5 leading-7 text-slate-600">{{ $product['description'] ?: 'Product details will be provided by the seller.' }}</p>
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="https://wa.me/?text={{ rawurlencode('Check out '.$product['name'].' on Veyora: '.route('products.show', $product['slug'])) }}" target="_blank" rel="noopener" class="rounded-full border border-emerald-200 px-4 py-2 text-xs font-bold text-emerald-800">Share product on WhatsApp ↗</a>
            @if(!empty($sellerProfile))<a href="{{ route('stores.show', ['supplierId'=>$sellerProfile['id'], 'slug'=>\Illuminate\Support\Str::slug($sellerProfile['business_name'] ?: 'veyora-store')]) }}" class="rounded-full border border-slate-200 px-4 py-2 text-xs font-bold text-slate-700">Visit seller store ↗</a>@endif
        </div>
        @if(!empty($sellerProfile))
        <section class="mt-5 rounded-2xl border border-slate-200 bg-white p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><p class="text-xs font-bold uppercase tracking-wide text-slate-400">Seller</p><h2 class="mt-1 font-extrabold">{{ $sellerProfile['business_name'] }}</h2></div>
            @if($reviewsUnavailable)
                <p class="text-xs text-amber-800">Verified reviews are temporarily unavailable.</p>
            @elseif(count($sellerReviews))
                    <div class="text-right"><p class="text-2xl leading-none tracking-wide text-amber-500" aria-label="Average seller rating {{ number_format($sellerRatingAverage,1) }} out of 5"><span class="relative inline-block text-slate-300">★★★★★<span class="absolute left-0 top-0 overflow-hidden text-amber-500" style="width: {{ ($sellerRatingAverage / 5) * 100 }}%">★★★★★</span></span></p><p class="text-xs text-slate-500">{{ count($sellerReviews) }} verified buyer review(s)</p></div>
                @else
                    <p class="text-xs text-slate-500">No verified seller reviews yet</p>
                @endif
            </div>
            @if(!$reviewsUnavailable && count($sellerReviews))
                <div class="mt-3 space-y-3 border-t border-slate-100 pt-3">
                    @foreach(array_slice($sellerReviews,0,3) as $sellerReview)
                    <article>
                        <div class="flex items-center justify-between gap-3"><p class="text-sm font-bold">{{ $sellerReview['reviewer_name'] }}</p><span class="text-sm tracking-wide text-amber-500">{{ str_repeat('★',(int)$sellerReview['rating']) }}<span class="text-slate-300">{{ str_repeat('☆',5-(int)$sellerReview['rating']) }}</span></span></div>
                        @if(!empty($sellerReview['review']))<p class="mt-1 text-sm leading-5 text-slate-600">{{ $sellerReview['review'] }}</p>@endif
                    </article>
                    @endforeach
                </div>
            @endif
            <p class="mt-3 text-[11px] text-slate-400">Reviews are submitted by buyers with paid, successfully delivered orders.</p>
        </section>
        @endif
        <div class="mt-6 grid gap-3 rounded-2xl bg-white p-4 text-sm sm:grid-cols-2"><div><span class="block text-xs font-bold uppercase tracking-wide text-slate-400">Ships from</span><b class="mt-1 block">{{ $product['origin_country'] ?? 'Supplier location pending' }}</b></div><div><span class="block text-xs font-bold uppercase tracking-wide text-slate-400">Delivery information</span><b class="mt-1 block">{{ $product['shipping_info'] ?? 'Confirm delivery estimate at checkout' }}</b></div></div>
        <p class="mt-5 text-sm font-semibold {{ $product['stock_quantity']>0?'text-emerald-700':'text-red-600' }}">{{ $product['stock_quantity']>0 ? $product['stock_quantity'].' available' : 'Currently unavailable' }}</p>
        @if($product['stock_quantity']>0)
        <form method="POST" action="{{ route('cart.add',$product['id']) }}" class="mt-6 flex flex-col gap-3 sm:mt-8">@csrf
            @if(($product['source_provider'] ?? '') === 'cj')
                <label class="block text-sm font-bold">Choose supplier option<select name="variant_id" required class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-4 py-3"><option value="">Select an available option</option>@foreach($variants as $variant)<option value="{{ $variant['id'] ?? '' }}" @disabled((int)($variant['stock'] ?? 0)<1)>{{ $variant['name'] ?? ($variant['sku'] ?? 'Variant') }} · {{ (int)($variant['stock'] ?? 0) }} available{{ isset($variant['price_ngn']) ? ' · ₦'.number_format((float)$variant['price_ngn'],2) : '' }}</option>@endforeach</select></label>
            @else
                @foreach($manualVariants as $group)
                    <label class="block text-sm font-bold">{{ $group['name'] ?? 'Product option' }}<select name="manual_options[{{ $group['name'] ?? 'Option' }}]" required class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-4 py-3"><option value="">Choose {{ strtolower($group['name'] ?? 'option') }}</option>@foreach(($group['options'] ?? []) as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select></label>
                @endforeach
            @endif
            <div class="flex flex-col items-stretch gap-3 sm:flex-row sm:items-center"><input type="number" name="quantity" value="1" min="1" max="20" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 sm:w-24"><button class="rounded-xl bg-emerald-700 px-8 py-3.5 text-center font-bold text-white sm:rounded-full">Add to cart</button></div>
        </form>
        @endif
    </div>
</div>
@endsection
