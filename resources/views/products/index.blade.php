@extends('layout')
@section('title','Explore products — Veyora Market')
@section('content')
<section class="catalog-hero"><div><p class="eyebrow">THE VEYORA MARKETPLACE</p><h1>Discover a little <em>more.</em></h1><p>Explore what’s available from Nigerian and international suppliers. Your next find may be one scroll away.</p></div><div class="catalog-count"><b>{{ count($products) }}</b><span>PRODUCTS<br>TO EXPLORE</span></div></section>
<div class="catalog-toolbar"><form method="GET" class="catalog-search"><span>⌕</span><input name="q" value="{{ request('q') }}" placeholder="Search by product name"><button>Search ↗</button></form><div class="catalog-sort-label">CURATED DISCOVERIES <span>·</span> LATEST FIRST</div></div>
<div class="category-filter"><a href="{{ route('products.index') }}" class="{{ !request('category') ? 'selected' : '' }}">Everything</a>@foreach($categories as $category)<a href="{{ route('products.index',['category'=>$category['id']]) }}" class="{{ request('category') == $category['id'] ? 'selected' : '' }}">{{ $category['name'] }}</a>@endforeach</div>
<div class="catalog-results"><span>{{ request('q') ? 'RESULTS FOR “'.request('q').'”' : 'EXPLORE THE COLLECTION' }}</span><span>{{ count($products) }} {{ count($products) === 1 ? 'ITEM' : 'ITEMS' }}</span></div>
<div class="featured-grid catalog-grid">@forelse($products as $product)@include('products.card',['product'=>$product])@empty<div class="empty-products"><span>⌕</span><h3>No finds on this search yet.</h3><p>Try a different product name or explore the full collection.</p><a href="{{ route('products.index') }}">Clear search ↗</a></div>@endforelse</div>
@endsection
