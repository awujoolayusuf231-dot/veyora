@extends('layout')
@section('title', $store['business_name'].' — Veyora Store')
@section('content')
<div class="veyora-storefront mx-auto max-w-7xl">
    <div class="mb-5 flex items-center justify-between gap-3">
        <a href="{{ route('products.index') }}" class="storefront-back">← Explore Veyora</a>
        <span class="storefront-label">Independent seller on Veyora</span>
    </div>

    <section class="storefront-hero">
        <div class="storefront-hero-inner">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <span class="storefront-pill"><span aria-hidden="true">✦</span> Seller storefront</span>
                    <span class="storefront-country">{{ $store['country'] ?: 'Marketplace seller' }}</span>
                </div>
                <h1 class="storefront-title">{{ $store['business_name'] ?: 'Veyora Seller' }}<span>.</span></h1>
                <p class="storefront-intro">A place to discover this seller’s collection, explore new finds and shop with confidence on Veyora.</p>
                <div class="storefront-actions">
                    <a href="#seller-products" class="storefront-button">Explore collection <span>↗</span></a>
                    <a href="https://wa.me/?text={{ rawurlencode('Shop '.$store['business_name'].' on Veyora: '.route('stores.show', ['supplierId'=>$store['id'], 'slug'=>$store['public_slug']])) }}" target="_blank" rel="noopener" class="storefront-button storefront-button-secondary">Share storefront <span>↗</span></a>
                </div>
            </div>
            <div class="storefront-stats">
                <div class="storefront-stat"><p class="storefront-stat-label">Collection</p><p class="storefront-stat-value">{{ count($products) }}</p><p class="storefront-stat-note">Available products</p></div>
                <div class="storefront-stat"><p class="storefront-stat-label">Buyer rating</p><p class="storefront-stat-value">{{ count($reviews) ? number_format($ratingAverage,1) : '—' }}<span class="ml-1 text-xl" style="color:var(--gold)">★</span></p><p class="storefront-stat-note">{{ count($reviews) }} verified review(s)</p></div>
            </div>
        </div>
        <div class="storefront-ribbon"><span><b>✦</b> Seller catalogue</span><span><b>✦</b> Verified-order feedback</span><span><b>✦</b> Powered by Veyora</span></div>
    </section>

    <section id="seller-products" class="storefront-section scroll-mt-8">
        <div class="storefront-section-head">
            <div><p class="storefront-label">Curated by this seller</p><h2 class="storefront-section-title">The collection<span>.</span></h2><p class="storefront-section-copy">Explore what’s available from {{ $store['business_name'] ?: 'this seller' }}.</p></div>
            <span class="storefront-count">{{ count($products) }} {{ count($products) === 1 ? 'item' : 'items' }}</span>
        </div>
        @if($products)
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4">
            @foreach($products as $product)
            @php($displayPrice = ($veyoraDisplayPrice)((float)$product['price'], (string)($product['currency'] ?? 'NGN')))
            <article class="storefront-product group">
                <a href="{{ route('products.show', $product['slug']) }}" class="block">
                    <div class="storefront-product-image">
                        @if(!empty($product['image_url']))<img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" loading="lazy">@else<div class="grid aspect-[4/4.5] place-items-center text-5xl" style="color:#9baa9b;background:#e9eee7">✳</div>@endif
                        <span class="storefront-available">Available</span>
                    </div>
                    <div class="storefront-product-body"><h3 class="storefront-product-name line-clamp-2">{{ $product['name'] }}</h3><p class="storefront-price">{{ $displayPrice['symbol'] }}{{ number_format($displayPrice['amount'], 2) }}</p><p class="storefront-stock">{{ (int)$product['stock_quantity'] }} in stock</p></div>
                </a>
                <div class="storefront-product-foot"><a href="{{ route('products.show', $product['slug']) }}">View details <span>↗</span></a><a href="https://wa.me/?text={{ rawurlencode('I found '.$product['name'].' on Veyora: '.route('products.show', $product['slug'])) }}" target="_blank" rel="noopener" aria-label="Share {{ $product['name'] }}" class="storefront-share">↗</a></div>
            </article>
            @endforeach
        </div>
        @else
        <div class="storefront-empty"><span class="text-3xl" style="color:var(--gold)">✳</span><h3>A collection in the making.</h3><p>This seller’s products will appear here when they are available.</p><a href="{{ route('products.index') }}" class="storefront-button mt-5">Explore all of Veyora ↗</a></div>
        @endif
    </section>

    @if(!$reviewsUnavailable && count($reviews))
    <section class="storefront-reviews">
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="storefront-label">Real buyer experiences</p><h2 class="storefront-section-title">Kind words from customers.</h2></div><div class="text-right"><p class="text-3xl font-semibold" style="color:var(--pine)">{{ number_format($ratingAverage,1) }} <span style="color:var(--gold)">★</span></p><p class="text-[10px]" style="color:var(--muted)">Based on {{ count($reviews) }} verified reviews</p></div></div>
        <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach(array_slice($reviews, 0, 6) as $review)
            <article class="storefront-review"><div class="flex items-center justify-between gap-3"><strong class="storefront-review-name">{{ $review['reviewer_name'] }}</strong><span class="storefront-review-stars">{{ str_repeat('★', (int)$review['rating']) }}</span></div>@if(!empty($review['review']))<p class="storefront-review-copy">“{{ $review['review'] }}”</p>@endif<p class="mt-4 text-[9px] font-extrabold uppercase tracking-wider" style="color:var(--pine)">Verified Veyora order</p></article>
            @endforeach
        </div>
    </section>
    @elseif($reviewsUnavailable)
    <p class="mt-10 text-center text-xs" style="color:var(--muted)">Buyer feedback is temporarily unavailable.</p>
    @endif

    <div class="storefront-cta"><div><p class="storefront-label">More to discover</p><h2>Your next great find is out there.</h2></div><a href="{{ route('products.index') }}" class="storefront-button">Explore Veyora ↗</a></div>
</div>
@endsection
