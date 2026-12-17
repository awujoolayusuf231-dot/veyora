@extends('layout')
@section('title', $store['business_name'].' — Veyora Store')
@section('content')
<div class="mx-auto max-w-7xl">
    <div class="mb-5 flex items-center justify-between gap-3">
        <a href="{{ route('products.index') }}" class="text-sm font-bold text-emerald-900 hover:text-emerald-700">← Explore Veyora</a>
        <span class="text-[10px] font-extrabold uppercase tracking-[.2em] text-slate-400">Independent seller on Veyora</span>
    </div>

    <section class="relative isolate overflow-hidden rounded-[2rem] bg-[#082f24] text-white shadow-2xl shadow-emerald-950/10">
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_85%_10%,rgba(198,166,99,.35),transparent_36%),radial-gradient(ellipse_at_10%_100%,rgba(16,122,82,.55),transparent_42%)]"></div>
        <div class="absolute -right-20 -top-28 -z-10 h-80 w-80 rounded-full border border-white/10"></div>
        <div class="absolute -right-5 -top-14 -z-10 h-52 w-52 rounded-full border border-white/10"></div>
        <div class="grid gap-8 px-6 py-9 sm:px-10 sm:py-14 lg:grid-cols-[1fr_auto] lg:items-end lg:px-14">
            <div class="max-w-3xl">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-2 rounded-full border border-emerald-100/20 bg-white/10 px-3 py-1.5 text-[10px] font-extrabold uppercase tracking-[.18em] text-emerald-100"><span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span> Seller storefront</span>
                    <span class="rounded-full border border-white/15 px-3 py-1.5 text-[10px] font-bold text-white/75">{{ $store['country'] ?: 'Marketplace seller' }}</span>
                </div>
                <h1 class="mt-6 max-w-3xl break-words font-serif text-4xl font-medium leading-[1.04] tracking-tight sm:text-6xl">{{ $store['business_name'] ?: 'Veyora Seller' }}<span class="text-[#d7bd7c]">.</span></h1>
                <p class="mt-4 max-w-xl text-sm leading-7 text-emerald-50/75 sm:text-base">A place to discover this seller’s collection, explore new finds and shop with confidence on Veyora.</p>
                <div class="mt-7 flex flex-wrap items-center gap-3">
                    <a href="#seller-products" class="inline-flex items-center gap-3 rounded-full bg-[#e5c982] px-6 py-3.5 text-xs font-black text-[#173c2d] transition hover:-translate-y-0.5 hover:bg-[#f0d99f]">Explore collection <span>↗</span></a>
                    <a href="https://wa.me/?text={{ rawurlencode('Shop '.$store['business_name'].' on Veyora: '.route('stores.show', ['supplierId'=>$store['id'], 'slug'=>$store['public_slug']])) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-3 rounded-full border border-white/25 px-6 py-3.5 text-xs font-bold text-white transition hover:bg-white/10">Share storefront <span>↗</span></a>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 lg:min-w-[260px]">
                <div class="rounded-2xl border border-white/10 bg-white/[.07] p-4 backdrop-blur"><p class="text-[9px] font-extrabold uppercase tracking-[.18em] text-emerald-100/65">Collection</p><p class="mt-2 text-3xl font-semibold">{{ count($products) }}</p><p class="mt-1 text-[11px] text-white/60">Available products</p></div>
                <div class="rounded-2xl border border-white/10 bg-white/[.07] p-4 backdrop-blur"><p class="text-[9px] font-extrabold uppercase tracking-[.18em] text-emerald-100/65">Buyer rating</p><p class="mt-2 text-3xl font-semibold">{{ count($reviews) ? number_format($ratingAverage,1) : '—' }}<span class="ml-1 text-base text-[#e5c982]">★</span></p><p class="mt-1 text-[11px] text-white/60">{{ count($reviews) }} verified review(s)</p></div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-x-6 gap-y-2 border-t border-white/10 bg-black/10 px-6 py-4 text-[10px] font-semibold tracking-wide text-emerald-50/75 sm:px-10 lg:px-14">
            <span class="inline-flex items-center gap-2"><span class="text-[#e5c982]">✦</span> Seller catalogue</span>
            <span class="inline-flex items-center gap-2"><span class="text-[#e5c982]">✦</span> Verified-order feedback</span>
            <span class="inline-flex items-center gap-2"><span class="text-[#e5c982]">✦</span> Powered by Veyora</span>
        </div>
    </section>

    <section id="seller-products" class="scroll-mt-8 pt-12 sm:pt-16">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div><p class="text-[10px] font-black uppercase tracking-[.22em] text-emerald-800">CURATED BY THIS SELLER</p><h2 class="mt-2 font-serif text-3xl font-medium tracking-tight text-slate-900 sm:text-4xl">The collection<span class="text-[#b58c3f]">.</span></h2><p class="mt-2 text-sm text-slate-500">Explore what’s available from {{ $store['business_name'] ?: 'this seller' }}.</p></div>
            <span class="rounded-full border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-600">{{ count($products) }} {{ count($products) === 1 ? 'item' : 'items' }}</span>
        </div>
        @if($products)
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4">
            @foreach($products as $product)
            @php($displayPrice = ($veyoraDisplayPrice)((float)$product['price'], (string)($product['currency'] ?? 'NGN')))
            <article class="group overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:border-emerald-900/20 hover:shadow-xl hover:shadow-emerald-950/10">
                <a href="{{ route('products.show', $product['slug']) }}" class="block">
                    <div class="relative overflow-hidden bg-[#f2f2ed]">
                        @if(!empty($product['image_url']))<img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" loading="lazy" class="aspect-[4/4.5] w-full object-cover transition duration-500 group-hover:scale-[1.04]">@else<div class="flex aspect-[4/4.5] items-center justify-center text-5xl text-slate-300">✳</div>@endif
                        <span class="absolute left-3 top-3 rounded-full bg-white/90 px-2.5 py-1 text-[9px] font-extrabold uppercase tracking-wider text-emerald-950 shadow-sm">Available</span>
                    </div>
                    <div class="p-3.5 sm:p-4"><h3 class="line-clamp-2 min-h-10 text-sm font-bold leading-5 text-slate-900">{{ $product['name'] }}</h3><p class="mt-2 text-base font-black tracking-tight text-emerald-900">{{ $displayPrice['symbol'] }}{{ number_format($displayPrice['amount'], 2) }}</p><p class="mt-1 text-[10px] text-slate-500">{{ (int)$product['stock_quantity'] }} in stock</p></div>
                </a>
                <div class="flex items-center justify-between border-t border-slate-100 px-3.5 py-3 sm:px-4"><a href="{{ route('products.show', $product['slug']) }}" class="text-[10px] font-extrabold text-emerald-900">View details <span>↗</span></a><a href="https://wa.me/?text={{ rawurlencode('I found '.$product['name'].' on Veyora: '.route('products.show', $product['slug'])) }}" target="_blank" rel="noopener" aria-label="Share {{ $product['name'] }}" class="grid h-8 w-8 place-items-center rounded-full border border-slate-200 text-sm text-slate-600 transition hover:border-emerald-800 hover:text-emerald-800">↗</a></div>
            </article>
            @endforeach
        </div>
        @else
        <div class="rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center"><span class="text-3xl text-emerald-800">✳</span><h3 class="mt-4 font-serif text-2xl text-slate-900">A collection in the making.</h3><p class="mt-2 text-sm text-slate-500">This seller’s products will appear here when they are available.</p><a href="{{ route('products.index') }}" class="mt-5 inline-flex rounded-full bg-emerald-900 px-5 py-3 text-xs font-bold text-white">Explore all of Veyora ↗</a></div>
        @endif
    </section>

    @if(!$reviewsUnavailable && count($reviews))
    <section class="mt-14 rounded-3xl border border-[#e8e3d6] bg-[#f7f5ee] p-6 sm:mt-20 sm:p-9">
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-[10px] font-black uppercase tracking-[.2em] text-emerald-800">REAL BUYER EXPERIENCES</p><h2 class="mt-2 font-serif text-3xl font-medium text-slate-900">Kind words from customers.</h2></div><div class="text-right"><p class="text-3xl font-semibold text-slate-900">{{ number_format($ratingAverage,1) }} <span class="text-[#b58c3f]">★</span></p><p class="text-[10px] text-slate-500">Based on {{ count($reviews) }} verified reviews</p></div></div>
        <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach(array_slice($reviews, 0, 6) as $review)
            <article class="rounded-2xl border border-[#e8e3d6] bg-white p-5"><div class="flex items-center justify-between gap-3"><strong class="text-sm text-slate-900">{{ $review['reviewer_name'] }}</strong><span class="text-sm tracking-wide text-[#b58c3f]">{{ str_repeat('★', (int)$review['rating']) }}</span></div>@if(!empty($review['review']))<p class="mt-3 text-sm leading-6 text-slate-600">“{{ $review['review'] }}”</p>@endif<p class="mt-4 text-[9px] font-extrabold uppercase tracking-wider text-emerald-800">Verified Veyora order</p></article>
            @endforeach
        </div>
    </section>
    @elseif($reviewsUnavailable)
    <p class="mt-10 text-center text-xs text-slate-400">Buyer feedback is temporarily unavailable.</p>
    @endif
    <div class="mt-12 flex flex-col items-center justify-between gap-4 rounded-3xl bg-[#0b392b] px-6 py-8 text-center text-white sm:flex-row sm:text-left sm:px-9"><div><p class="text-[9px] font-extrabold uppercase tracking-[.2em] text-[#e5c982]">MORE TO DISCOVER</p><h2 class="mt-2 font-serif text-2xl">Your next great find is out there.</h2></div><a href="{{ route('products.index') }}" class="shrink-0 rounded-full bg-[#e5c982] px-6 py-3 text-xs font-black text-[#173c2d]">Explore Veyora ↗</a></div>
</div>
@endsection
