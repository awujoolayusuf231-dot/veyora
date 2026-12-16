<article class="product-card group">
    <a href="{{ route('products.show',$product['slug']) }}" class="product-card-link">
        <div class="product-card-image">
            @if(!empty($product['image_url']))<img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" loading="lazy">@else<div class="product-placeholder"><span>V.</span></div>@endif
            <span class="product-origin">{{ $product['origin_country'] ?? 'VEYORA FIND' }}</span><span class="product-quick-arrow">↗</span>
        </div>
        <div class="product-info"><div class="product-meta"><span>{{ (int)$product['stock_quantity'] > 0 ? 'AVAILABLE NOW' : 'CURRENTLY UNAVAILABLE' }}</span><span>VEYORA / FIND</span></div><h3 class="product-name">{{ $product['name'] }}</h3><div class="product-price-row">@php($displayPrice = ($veyoraDisplayPrice)((float)$product['price'], (string)($product['currency'] ?? 'NGN')))
                <div><p class="product-price">{{ $displayPrice['symbol'] }}{{ number_format($displayPrice['amount'],2) }}</p>@if($displayPrice['converted'])<span class="text-[10px] text-slate-500">Approximate display price</span>@endif</div><span class="product-view">View item ↗</span></div></div>
    </a>
</article>
