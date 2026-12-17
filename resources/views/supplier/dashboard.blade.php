@extends('layout')
@section('title','Supplier studio — Veyora Market')
@section('content')
@if($reviewsUnavailable)<p role="status" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Seller review information is temporarily unavailable because the reviews database table is not ready. Your store and order information is still available.</p>@endif
<section class="workspace-hero supplier-workspace-hero"><div><p class="eyebrow">VEYORA / SUPPLIER SPACE</p><h1>Make your store<br><em>stand out.</em></h1><p>Keep your catalogue clear, your business profile complete and your orders moving.</p></div><a href="{{ route('supplier.products.create') }}" class="button-primary">＋ Add a product</a></section>
<section class="seller-fulfilment-stats">
    <article><small>YOUR ORDERS</small><strong>{{ $stats['orders'] }}</strong><span>Orders containing your products</span></article>
    <article><small>PAID ORDERS</small><strong>{{ $stats['paid_orders'] }}</strong><span>Payments confirmed</span></article>
    <article><small>NEEDS FULFILMENT</small><strong>{{ $stats['to_fulfil'] }}</strong><span>Orders to prepare or dispatch</span></article>
    <article><small>IN TRANSIT</small><strong>{{ $stats['in_transit'] }}</strong><span>Shipments on the way</span></article>
    <article><small>DELIVERED</small><strong>{{ $stats['delivered'] }}</strong><span>Shipments marked delivered</span></article>
    <article><small>SELLER RATING</small><strong>{{ $stats['rating_count'] ? str_repeat('★',(int)round($stats['rating_average'])).str_repeat('☆',5-(int)round($stats['rating_average'])) : '—' }}</strong><span>{{ $stats['rating_count'] }} verified buyer review(s)</span></article>
</section>
<section class="customer-action-grid supplier-action-grid"><a href="{{ route('supplier.products') }}"><span>▦</span><small>YOUR CATALOGUE</small><h2>Manage products</h2><p>Review your submitted listings and their publishing status.</p><b>Open catalogue ↗</b></a><a href="{{ route('supplier.profile') }}"><span>◎</span><small>YOUR BUSINESS</small><h2>Store profile</h2><p>Keep your supplier details and origin information up to date.</p><b>Edit business profile ↗</b></a><a href="{{ route('supplier.orders') }}"><span>▤</span><small>ORDER FULFILMENT</small><h2>Orders & tracking</h2><p>View paid orders containing your products and update shipments.</p><b>View your orders ↗</b></a><a href="{{ route('supplier.subscription') }}"><span>♛</span><small>SELLER MEMBERSHIP</small><h2>Plans & billing</h2><p>Choose a monthly plan, manage renewals and view your subscription payment history.</p><b>Manage membership ↗</b></a></section>
<section class="supplier-reminder"><div><p class="eyebrow">A GOOD STORE STARTS WITH THE DETAILS</p><h2>Give customers the information they need.</h2><p>Clear product descriptions, accurate stock, country of origin and delivery information help customers understand what they're buying.</p></div><a href="{{ route('supplier.profile') }}">Complete your profile ↗</a></section>
@endsection
