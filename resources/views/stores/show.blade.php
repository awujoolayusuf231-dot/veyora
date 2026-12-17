@extends('layout')
@section('title', $store['business_name'].' — Veyora Store')
@section('content')
<div class="mx-auto max-w-6xl">
    <a href="{{ route('products.index') }}" class="text-sm font-bold text-emerald-800">← Explore Veyora</a>
    <section class="mt-5 overflow-hidden rounded-3xl border border-emerald-100 bg-white">
        <div class="bg-gradient-to-r from-emerald-950 via-emerald-800 to-teal-700 px-6 py-10 text-white sm:px-10 sm:py-14">
            <p class="text-xs font-extrabold uppercase tracking-[.2em] text-emerald-200">VEYORA VERIFIED MARKETPLACE SELLER</p>
            <h1 class="mt-3 text-3xl font-black sm:text-5xl">{{ $store['business_name'] ?: 'Veyora Seller' }}</h1>
            <p class="mt-3 text-sm text-emerald-100">{{ $store['country'] ?: 'Marketplace seller' }} · {{ ucfirst($store['supplier_type'] ?: 'seller') }} seller</p>
            <div class="mt-5 flex flex-wrap items-center gap-3">
                <span class="rounded-full bg-white/15 px-3 py-1.5 text-xs font-bold">Veyora seller profile</span>
                @if($reviewsUnavailable)
                    <span class="text-xs text-emerald-100">Reviews temporarily unavailable</span>
                @elseif(count($reviews))
                    <span class="text-sm font-bold text-amber-200">★ {{ number_format($ratingAverage, 1) }}/5 · {{ count($reviews) }} verified review(s)</span>
                @else
                    <span class="text-xs text-emerald-100">No verified reviews yet</span>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4 sm:px-8">
            <div><p class="text-xs font-bold uppercase tracking-wider text-slate-400">Seller catalogue</p><p class="mt-1 text-sm text-slate-600">{{ count($products) }} active product(s)</p></div>
            <a href="https://wa.me/?text={{ rawurlencode('Shop '.$store['business_name'].' on Veyora: '.route('stores.show', ['supplierId'=>$store['id'], 'slug'=>$store['public_slug']])) }}" target="_blank" rel="noopener" class="rounded-full bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white">Share this store ↗</a>
        </div>
    </section>

    @if(!$reviewsUnavailable && count($reviews))
    <section class="mt-8">
        <h2 class="text-xl font-black">Buyer feedback</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach(array_slice($reviews, 0, 6) as $review)
            <article class="rounded-2xl border border-slate-200 bg-white p-4">
                <div class="flex items-center justify-between gap-2"><strong class="text-sm">{{ $review['reviewer_name'] }}</strong><span class="text-amber-500">{{ str_repeat('★', (int)$review['rating']) }}</span></div>
                @if(!empty($review['review']))<p class="mt-2 text-sm leading-6 text-slate-600">{{ $review['review'] }}</p>@endif
            </article>
            @endforeach
        </div>
    </section>
    @endif

    <section class="mt-9">
        <div class="flex items-end justify-between gap-3"><div><p class="text-xs font-extrabold uppercase tracking-widest text-emerald-700">SHOP THIS SELLER</p><h2 class="mt-1 text-2xl font-black">Available products</h2></div><span class="text-sm text-slate-500">{{ count($products) }} items</span></div>
        @if($products)
        <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach($products as $product)
            <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                <a href="{{ route('products.show', $product['slug']) }}" class="block">
                    @if(!empty($product['image_url']))<img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" loading="lazy" class="aspect-square w-full object-cover">@else<div class="flex aspect-square items-center justify-center bg-slate-50 text-5xl text-slate-300">◇</div>@endif
                    <div class="p-3"><h3 class="line-clamp-2 min-h-10 text-sm font-bold text-slate-900">{{ $product['name'] }}</h3><p class="mt-2 font-black text-emerald-800">₦{{ number_format((float)$product['price'], 2) }}</p><p class="mt-1 text-xs text-slate-500">{{ (int)$product['stock_quantity'] }} available</p></div>
                </a>
                <div class="border-t border-slate-100 px-3 py-2"><a class="text-xs font-bold text-emerald-800" href="https://wa.me/?text={{ rawurlencode('I found '.$product['name'].' on Veyora: '.route('products.show', $product['slug'])) }}" target="_blank" rel="noopener">Share product ↗</a></div>
            </article>
            @endforeach
        </div>
        @else
        <div class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">This seller has no active products available right now.</div>
        @endif
    </section>
</div>
@endsection
