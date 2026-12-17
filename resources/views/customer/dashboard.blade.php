@extends('layout')
@section('title','My Veyora — Account')
@section('content')
<section class="workspace-hero customer-workspace-hero"><div><p class="eyebrow">YOUR VEYORA / MEMBER SPACE</p><h1>Good to see you,<br><em>{{ session('supabase.profile.full_name') ?: session('supabase.user.email') }}.</em></h1><p>Your shopping space is right here. Pick up where you left off or discover something new.</p></div><a href="{{ route('products.index') }}" class="button-primary">Explore products ↗</a></section>
<section class="buyer-order-summary">
    <article><small>ALL ORDERS</small><strong>{{ $stats['orders'] }}</strong><span>Your purchases</span></article>
    <article><small>PAYMENT PENDING</small><strong>{{ $stats['awaiting_payment'] }}</strong><span>Awaiting payment confirmation</span></article>
    <article><small>IN PROGRESS</small><strong>{{ $stats['in_progress'] }}</strong><span>Being prepared or shipped</span></article>
    <article><small>DELIVERED</small><strong>{{ $stats['delivered'] }}</strong><span>Completed deliveries</span></article>
</section>
<section class="customer-action-grid"><a href="{{ route('products.index') }}"><span>⌕</span><small>KEEP DISCOVERING</small><h2>Explore the marketplace</h2><p>Find products from local and international suppliers.</p><b>Browse products ↗</b></a><a href="{{ route('cart.index') }}"><span>♧</span><small>READY WHEN YOU ARE</small><h2>Your shopping bag</h2><p>Review your finds and continue to checkout.</p><b>View your bag ↗</b></a><a href="{{ route('notifications.index') }}"><span>♧</span><small>ACCOUNT UPDATES</small><h2>Notifications</h2><p>Review payment confirmations and delivery updates in one place.</p><b>Open inbox ↗</b></a></section>
<section class="orders-section" id="orders"><div class="orders-heading"><div><p class="eyebrow">YOUR PURCHASES</p><h2>Order history.</h2><p>Keep an eye on payment and delivery progress.</p></div><span>{{ count($orders) }} {{ count($orders) === 1 ? 'ORDER' : 'ORDERS' }}</span></div>
<div class="orders-list">@forelse($orders as $order)
    <article class="order-row">
        <a href="{{ route('orders.show',$order['id']) }}" class="flex flex-wrap items-center justify-between gap-4">
            <div><small>{{ \\Illuminate\\Support\\Carbon::parse($order['created_at'])->format('d M Y · H:i') }}</small><strong>{{ $order['order_number'] }}</strong></div>
            <div class="order-statuses"><span class="status-pill">{{ ucfirst($order['status']) }}</span><span class="status-pill {{ $order['payment_status']==='paid'?'paid':'pending' }}">{{ ucfirst($order['payment_status']) }}</span><b>{{ $order['currency'] }} {{ number_format((float)$order['total'],2) }}</b>@if(($order['payment_status'] ?? '') !== 'paid' && ($order['status'] ?? '') === 'pending')<span class="text-xs font-extrabold text-emerald-800">View / resume ↗</span>@endif<i>↗</i></div>
        </a>
        @if(($order['payment_status'] ?? '') === 'pending' && ($order['status'] ?? '') === 'pending' && empty($order['payment_authorization_url']))
            <form method="POST" action="{{ route('orders.destroy',$order['id']) }}" class="mt-2 text-right" onsubmit="return confirm('Remove this unpaid pending order?')">
                @csrf @method('DELETE')
                <button type="submit" class="text-xs font-bold text-rose-700 underline underline-offset-4">Delete unpaid order</button>
            </form>
        @endif
    </article>
@empty<div class="empty-orders"><span>✳</span><h3>Your story starts with a find.</h3><p>You haven't placed an order yet. Explore the marketplace when you're ready.</p><a href="{{ route('products.index') }}">Start exploring ↗</a></div>@endforelse</div></section>
@endsection
