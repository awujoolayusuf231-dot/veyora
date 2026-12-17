@extends('layout')
@section('title','Order '.$order['order_number'])
@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    @if($reviewsUnavailable)<p role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Review information is temporarily unavailable. Your order and payment details are unaffected.</p>@endif
    <section class="rounded-3xl border border-slate-200 bg-white p-6 sm:p-8">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="text-xs font-extrabold uppercase tracking-[.2em] text-emerald-700">Order confirmation</p><h1 class="mt-2 text-2xl font-black sm:text-3xl">{{ $order['order_number'] }}</h1><p class="mt-1 text-sm text-slate-500">Placed {{ \Illuminate\Support\Carbon::parse($order['created_at'])->format('d M Y, H:i') }}</p></div>
            <span class="rounded-full px-3 py-2 text-xs font-extrabold {{ ($order['payment_status'] ?? '')==='paid'?'bg-emerald-50 text-emerald-800':'bg-amber-50 text-amber-800' }}">Payment: {{ ucfirst($order['payment_status'] ?? 'unpaid') }}</span>
        </div>
        @if(($order['payment_status'] ?? '') !== 'paid' && ($order['status'] ?? '') === 'pending')
        <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4">
            <p class="text-sm font-bold text-amber-900">Looks like you left checkout before completing payment.</p>
            <p class="mt-1 text-xs leading-5 text-amber-800">Your saved items are still here. Restore them to your cart, review current availability and complete checkout whenever you're ready.</p>
            <form method="POST" action="{{ route('orders.restore-cart',$order['id']) }}" class="mt-3">@csrf<button type="submit" class="rounded-full bg-emerald-800 px-5 py-2.5 text-xs font-extrabold text-white">Restore items to my cart ↗</button></form>
        </div>
        @endif
        @if(($order['payment_status'] ?? '') === 'pending' && ($order['status'] ?? '') === 'pending' && empty($order['payment_authorization_url']))
            <form method="POST" action="{{ route('orders.destroy',$order['id']) }}" class="mt-4" onsubmit="return confirm('Permanently remove this unpaid pending order?')">
                @csrf @method('DELETE')
                <button type="submit" class="rounded-full border border-rose-200 px-4 py-2 text-xs font-extrabold text-rose-700 hover:bg-rose-50">Delete unpaid order</button>
            </form>
        @elseif(($order['payment_status'] ?? '') === 'pending' && ($order['status'] ?? '') === 'pending')
            <p class="mt-4 text-xs text-slate-500">This checkout has an active payment link, so it cannot be deleted while payment may still be completed.</p>
        @endif
        <div class="mt-6 divide-y divide-slate-100">
            @foreach($items as $item)
            <div class="flex justify-between gap-4 py-3 text-sm"><span class="min-w-0">{{ $item['product_name'] }} <span class="text-slate-400">× {{ $item['quantity'] }}</span>@if(!empty($item['selected_variant_name']))<small class="mt-1 block text-slate-500">Option: {{ $item['selected_variant_name'] }} @if(!empty($item['supplier_sku']))· {{ $item['supplier_sku'] }}@endif</small>@endif</span><strong class="shrink-0">₦{{ number_format((float)$item['line_total'],2) }}</strong></div>
            @endforeach
        </div>
        <div class="space-y-2 border-t border-slate-200 pt-4 text-sm"><div class="flex justify-between"><span class="text-slate-500">Items subtotal</span><b>₦{{ number_format((float)$order['subtotal'],2) }}</b></div><div class="flex justify-between"><span class="text-slate-500">Prepaid shipping · {{ $order['shipping_method'] ?? 'Delivery' }}</span><b>₦{{ number_format((float)$order['shipping_fee'],2) }}</b></div>
        @if((float)($order['delivery_fee_on_arrival'] ?? 0) > 0)
            <div class="flex justify-between gap-4 text-emerald-700"><span>Delivery fee due to courier on arrival</span><b>₦{{ number_format((float)$order['delivery_fee_on_arrival'],2) }}</b></div>
        @endif
        @if(str_contains((string)($order['shipping_estimate'] ?? ''), 'confirmed by assigned delivery partner'))
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs leading-5 text-amber-900">Your delivery fee has not been added to the online payment. Veyora logistics will contact you to confirm the delivery cost before dispatch.</div>
        @endif
        @if(!empty($order['delivery_provider']) || !empty($order['delivery_assigned_name']) || !empty($order['delivery_assigned_phone']))
            <div class="mt-3 rounded-xl border border-emerald-100 bg-emerald-50 p-3 text-sm text-emerald-950">
                <p class="font-extrabold">Your assigned delivery contact</p>
                @if(!empty($order['delivery_provider']))<p class="mt-1">Logistics: {{ $order['delivery_provider'] }}</p>@endif
                @if(!empty($order['delivery_assigned_name']))<p>Driver / contact: {{ $order['delivery_assigned_name'] }}</p>@endif
                @if(!empty($order['delivery_assigned_phone']))<p>Phone: <a class="font-bold underline" href="tel:{{ $order['delivery_assigned_phone'] }}">{{ $order['delivery_assigned_phone'] }}</a></p>@endif
                @if((float)($order['delivery_fee_on_arrival'] ?? 0) > 0)<p class="mt-1 font-bold">Agreed delivery fee: ₦{{ number_format((float)$order['delivery_fee_on_arrival'],2) }} · Pay directly on arrival.</p>@else<p class="mt-1 text-xs">The delivery fee has not been confirmed yet. Your assigned contact will agree the amount with you before dispatch.</p>@endif
            </div>
        @endif
        @if(!empty($order['shipping_estimate']))<p class="text-xs text-slate-500">Estimated transit: {{ $order['shipping_estimate'] }}</p>@endif</div><div class="mt-4 flex justify-between border-t border-slate-200 pt-4 text-lg font-black"><span>Order total</span><span>₦{{ number_format((float)$order['total'],2) }}</span></div>
    </section>

    <section class="rounded-3xl border border-slate-200 bg-white p-6 sm:p-8">
        <div class="flex items-center justify-between gap-3"><div><p class="text-xs font-extrabold uppercase tracking-[.2em] text-emerald-700">Delivery updates</p><h2 class="mt-1 text-xl font-black">Track your order</h2></div><span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold">{{ str_replace('_',' ',ucfirst($order['status'])) }}</span></div>
        @foreach($cjFulfilments as $cjFulfilment)
        <article class="mt-5 rounded-2xl border border-sky-100 bg-sky-50/60 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-extrabold">International supplier · {{ $cjFulfilment['origin_country_code'] }}</h3><span class="rounded-full bg-white px-3 py-1 text-xs font-bold text-sky-800">{{ str_replace('_',' ',ucfirst($cjFulfilment['cj_order_status'] ?: $cjFulfilment['status'])) }}</span></div>
            <p class="mt-1 text-sm text-slate-600">Shipping service: {{ $cjFulfilment['logistic_name'] }}</p>
            @if($cjFulfilment['tracking_number'])<p class="mt-2 text-sm text-slate-700">Tracking number: <strong class="text-slate-950">{{ $cjFulfilment['tracking_number'] }}</strong></p>@endif
            @if($cjFulfilment['tracking_provider'])<p class="mt-1 text-xs text-slate-500">Carrier: {{ $cjFulfilment['tracking_provider'] }}</p>@endif
            @if($cjFulfilment['tracking_url'])<a href="{{ $cjFulfilment['tracking_url'] }}" target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex rounded-xl bg-sky-700 px-4 py-2.5 text-sm font-bold text-white">Track with carrier ↗</a>@elseif(!$cjFulfilment['tracking_number'])<p class="mt-2 text-xs text-slate-500">Your supplier is preparing the parcel. Tracking details will appear here after dispatch.</p>@endif
            @if($cjFulfilment['last_synced_at'])<p class="mt-2 text-[11px] text-slate-400">Last tracking update: {{ \Illuminate\Support\Carbon::parse($cjFulfilment['last_synced_at'])->format('d M Y, H:i') }}</p>@endif
        </article>
        @endforeach
        @forelse($shipments as $shipment)
        <article class="mt-5 rounded-2xl border border-slate-100 bg-slate-50 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-extrabold">{{ $shipment['carrier'] ?: 'Delivery partner' }}</h3><span class="rounded-full bg-white px-3 py-1 text-xs font-bold text-emerald-800">{{ str_replace('_',' ',ucfirst($shipment['status'])) }}</span></div>
            @if($shipment['tracking_number'])<p class="mt-2 text-sm text-slate-600">Tracking number: <strong class="text-slate-900">{{ $shipment['tracking_number'] }}</strong></p>@endif
            @if($shipment['estimated_delivery_at'])<p class="mt-1 text-sm text-slate-600">Estimated delivery: {{ \Illuminate\Support\Carbon::parse($shipment['estimated_delivery_at'])->format('d M Y') }}</p>@endif
            @if($shipment['shipped_at'])<p class="mt-1 text-xs text-slate-500">Dispatched: {{ \Illuminate\Support\Carbon::parse($shipment['shipped_at'])->format('d M Y, H:i') }}</p>@endif
            @if($shipment['delivered_at'])<p class="mt-1 text-xs font-semibold text-emerald-700">Delivered: {{ \Illuminate\Support\Carbon::parse($shipment['delivered_at'])->format('d M Y, H:i') }}</p>@endif
            @if($shipment['tracking_url'])<a href="{{ $shipment['tracking_url'] }}" target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white">Track with carrier ↗</a>@endif
        </article>
        @empty
        @if(count($cjFulfilments) === 0)<div class="mt-5 rounded-2xl border border-dashed border-slate-200 p-5 text-sm text-slate-500">Your order is {{ $order['payment_status']==='paid'?'being prepared. Tracking details will appear here once a shipment is assigned.':'awaiting confirmed payment.' }}</div>@endif
        @endforelse
    </section>

    @if(!$reviewsUnavailable && ($order['payment_status'] ?? '') === 'paid' && ($order['status'] ?? '') === 'delivered')
    <section class="rounded-3xl border border-slate-200 bg-white p-6 sm:p-8">
        <div><p class="text-xs font-extrabold uppercase tracking-[.2em] text-emerald-700">Verified delivery feedback</p><h2 class="mt-1 text-2xl font-black">Review your sellers</h2><p class="mt-2 text-sm text-slate-500">Only participants in this delivered order can leave feedback. Your registered name will be shown with your review.</p></div>
        <div class="mt-5 space-y-4">
            @foreach($sellerReviewTargets as $target)
            <article class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <h3 class="font-extrabold">{{ $target['name'] }}</h3>
                @if($target['reviewed'])
                    <p class="mt-2 text-sm font-semibold text-emerald-800">You have already reviewed this seller for this order.</p>
                @else
                    <form method="POST" action="{{ route('orders.reviews.seller',[$order['id'],$target['id']]) }}" class="mt-3 space-y-3">
                        @csrf
                        <div><p class="text-xs font-bold text-slate-600">Tap a star to rate from 1 to 5</p><div data-star-picker class="mt-1 flex gap-1">
                            <input type="hidden" name="rating" value="" required>
                            @for($star=1;$star<=5;$star++)<button type="button" data-value="{{ $star }}" aria-label="{{ $star }} star{{ $star===1?'':'s' }}" onclick="const g=this.parentElement;g.querySelector('input[name=rating]').value=this.dataset.value;g.querySelectorAll('button[data-value]').forEach(b=>{const on=Number(b.dataset.value)<=Number(this.dataset.value);b.classList.toggle('text-amber-400',on);b.classList.toggle('text-slate-300',!on)});" class="text-3xl leading-none text-slate-300 transition hover:scale-110">★</button>@endfor
                        </div></div>
                        <label class="block text-xs font-semibold text-slate-600">Your experience (optional)<textarea name="review" rows="3" maxlength="2000" placeholder="Share honest feedback about this seller..." class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm"></textarea></label>
                        <button class="rounded-full bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white">Submit verified review</button>
                    </form>
                @endif
            </article>
            @endforeach
        </div>
        <div class="mt-6 border-t border-slate-100 pt-5"><h3 class="font-extrabold">Reviews for this order</h3>
            @forelse($orderReviews as $review)
                <article class="mt-3 rounded-xl bg-slate-50 p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2"><div><p class="font-bold">{{ $review['reviewer_name'] }}</p><p class="text-xs text-slate-500">{{ $review['reviewer_role']==='buyer'?'Buyer review':'Seller review' }} · {{ \Illuminate\Support\Carbon::parse($review['created_at'])->format('d M Y') }}</p></div><span class="text-lg tracking-wide text-amber-500" aria-label="{{ $review['rating'] }} out of 5 stars">{{ str_repeat('★',(int)$review['rating']) }}<span class="text-slate-300">{{ str_repeat('☆',5-(int)$review['rating']) }}</span></span></div>
                    @if(!empty($review['review']))<p class="mt-2 text-sm leading-6 text-slate-700">{{ $review['review'] }}</p>@endif
                </article>
            @empty<p class="mt-2 text-sm text-slate-500">No reviews have been submitted for this order yet.</p>@endforelse
        </div>
    </section>
    @endif

    @if($cjFulfilmentsUnavailable)<p role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">International supplier tracking information is temporarily unavailable. Other order details remain available.</p>@endif

    <section class="rounded-3xl bg-slate-900 p-6 text-white sm:p-7"><p class="text-xs font-bold uppercase tracking-[.2em] text-emerald-300">Delivery address</p><p class="mt-2 font-bold">{{ $order['shipping_name'] }} · {{ $order['shipping_phone'] }}</p><p class="mt-1 text-sm text-slate-300">{{ $order['shipping_address'] }}, {{ $order['shipping_city'] }}, {{ $order['shipping_state'] }}@if(!empty($order['shipping_postal_code'])) {{ $order['shipping_postal_code'] }}@endif, {{ $order['shipping_country'] ?? 'Nigeria' }}</p><a href="{{ route('products.index') }}" class="mt-5 inline-block font-bold text-emerald-300">Continue shopping →</a></section>
</div>
@endsection
