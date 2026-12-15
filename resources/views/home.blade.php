@extends('layout')
@section('title','Discover your next great find — Veyora Market')
@section('content')
@php($heroProduct = collect($products)->first(fn($p) => !empty($p['image_url'])))
<section class="home-hero">
    <div class="hero-desktop">
        <div class="hero-copy">
            <div class="hero-kicker"><span></span> THE MARKETPLACE WITHOUT THE LIMITS</div>
            <h1>Your next great find<br><em>starts here.</em></h1>
            <p class="hero-problem">Finding something worth buying shouldn't mean opening ten tabs.</p>
            <p class="hero-agitate">Too many stores. Endless scrolling. Local and international finds scattered everywhere.</p>
            <p class="hero-solution">Bring your search to Veyora. Explore products from Nigerian and international suppliers, all in one place.</p>
            <div class="hero-actions"><a href="{{ route('products.index') }}" class="button-primary">Explore the marketplace <span>↗</span></a><a href="{{ route('products.index',['origin'=>'Nigeria']) }}" class="button-quiet">Shop Nigerian finds</a></div>
            <div class="hero-proofline"><span><b>01</b> One place to explore</span><span><b>02</b> Local + global finds</span><span><b>03</b> Simple to get started</span></div>
        </div>
        <div class="hero-artwork">
            <div class="hero-art-top"><span>THE VEYORA EDIT</span><span>DISCOVER / 001</span></div>
            <div class="hero-feature-card">
                @if($heroProduct && !empty($heroProduct['image_url']))<img src="{{ $heroProduct['image_url'] }}" alt="{{ $heroProduct['name'] }}" loading="eager">@else<div class="hero-abstract"><div class="abstract-orbit orbit-one"></div><div class="abstract-orbit orbit-two"></div><div class="abstract-sun"></div><span>FIND<br>YOUR<br>NEXT.</span></div>@endif
                <div class="hero-image-caption"><span>GOOD THINGS ARE OUT THERE</span><b>GO FIND THEM <i>↗</i></b></div>
            </div>
            <div class="floating-note"><span class="note-star">✳</span><div><small>THE WORLD, OPENED UP</small><strong>Shop local.<br>Discover global.</strong></div></div>
            <div class="hero-side-index">V / M</div>
        </div>
    </div>
    <div class="hero-mobile">
        <div class="mobile-hero-top"><span class="hero-kicker"><span></span> YOUR NEXT FIND IS CLOSER</span><span class="mobile-edition">VEYORA / 001</span></div>
        <h1>Good finds.<br><em>Great discoveries.</em></h1>
        <p class="mobile-hero-problem">Still jumping between stores to find what you need?</p>
        <p class="mobile-hero-solution">Explore Nigerian and international products together, right here on Veyora.</p>
        <a href="{{ route('products.index') }}" class="button-primary mobile-hero-button">Start exploring <span>↗</span></a>
        <div class="mobile-hero-visual">
            @if($heroProduct && !empty($heroProduct['image_url']))<img src="{{ $heroProduct['image_url'] }}" alt="{{ $heroProduct['name'] }}" loading="eager">@else<div class="mobile-art-fallback"><span>✳</span><b>THE WORLD<br>OF GOOD FINDS</b></div>@endif
            <div class="mobile-visual-tag"><small>DISCOVER SOMETHING DIFFERENT</small><b>THIS IS VEYORA.</b></div>
        </div>
        <div class="mobile-hero-foot"><span>LOCAL FINDS</span><i></i><span>GLOBAL FINDS</span><i></i><span>ONE MARKETPLACE</span></div>
    </div>
</section>
<section class="discovery-strip"><div><span class="strip-icon">✳</span><div><b>Not just another shopping list.</b><small>A fresh way to discover what’s out there.</small></div></div><a href="{{ route('products.index') }}">See what’s waiting <span>↗</span></a></section>
<section class="category-section" id="collections"><div class="section-heading"><div><p class="eyebrow">FIND YOUR KIND OF GOOD</p><h2>Explore by <em>interest.</em></h2><p>Start with what you love. See where it takes you.</p></div><a class="text-link desktop-only" href="{{ route('products.index') }}">All products <span>↗</span></a></div>
    @if(count($categories))<div class="category-grid">@foreach($categories as $index=>$category)<a class="category-tile category-tile-{{ $index % 5 }}" href="{{ route('products.index',['category'=>$category['id']]) }}"><span class="category-number">0{{ $index+1 }}</span><strong>{{ $category['name'] }}</strong><span class="category-arrow">↗</span></a>@endforeach</div>@else<div class="empty-category">New collections are being prepared. Explore all products to see what’s available.</div>@endif
</section>
<section class="origin-section"><div class="origin-copy"><p class="eyebrow">CLOSER TO HOME. FURTHER AFIELD.</p><h2>Two worlds.<br><em>One marketplace.</em></h2><p>Sometimes the best find is made close to home. Sometimes it comes from somewhere new. Browse both, compare your options and choose what feels right.</p><div class="origin-actions"><a href="{{ route('products.index',['origin'=>'Nigeria']) }}">Discover Nigerian products <span>↗</span></a><a href="{{ route('products.index',['origin'=>'international']) }}">Explore global finds <span>↗</span></a></div></div><div class="origin-visual"><div class="origin-orbit"><span>LOCAL</span><b>×</b><span>GLOBAL</span></div><div class="origin-caption">THE WORLD<br>IS YOUR MARKET.</div></div></section>
<section class="featured-section"><div class="section-heading"><div><p class="eyebrow">A LITTLE INSPIRATION</p><h2>Finds worth a <em>closer look.</em></h2><p>Take a look around. Your next favourite could be here.</p></div><a class="text-link" href="{{ route('products.index') }}">View the collection <span>↗</span></a></div><div class="featured-grid">@forelse($products as $product)@include('products.card',['product'=>$product])@empty<div class="empty-products"><span>✳</span><h3>The shelves are getting ready.</h3><p>When products are listed and published, you’ll find them here.</p><a href="{{ route('products.index') }}">Explore the marketplace ↗</a></div>@endforelse</div></section>
<section class="final-cta"><div class="cta-mark">V.</div><div><p class="eyebrow">YOUR NEXT DISCOVERY AWAITS</p><h2>Found what you’re<br><em>looking for?</em></h2><p>Start exploring. There’s more to discover on Veyora.</p></div><a href="{{ route('products.index') }}" class="button-light">Shop the marketplace <span>↗</span></a></section>
@endsection
