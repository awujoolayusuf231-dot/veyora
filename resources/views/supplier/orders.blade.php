@extends('layout')
@section('title','Supplier orders')
@section('content')
<div class="flex flex-wrap items-end justify-between gap-3"><div><a href="{{ route('supplier.dashboard') }}" class="text-sm font-bold text-emerald-800">← Supplier hub</a><h1 class="mt-2 text-3xl font-black">Orders & fulfilment</h1><p class="mt-1 text-sm text-slate-500">Paid orders containing your products and tracking updates assigned to your store.</p></div><span class="rounded-full bg-slate-100 px-3 py-2 text-xs font-bold">{{ count($orders) }} orders</span></div>
@if($reviewsUnavailable)<p role="status" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Verified review information is temporarily unavailable because the reviews database table is not ready. Order and shipment details remain available.</p>@endif
<div class="mt-6 space-y-4">@forelse($orders as $order)<article class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6"><div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="font-black">{{ $order['order_number'] }}</h2><p class="mt-1 text-xs text-slate-500">{{ \Illuminate\Support\Carbon::parse($order['created_at'])->format('d M Y, H:i') }}</p></div><div class="flex gap-2"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold">{{ ucfirst($order['status']) }}</span><span class="rounded-full {{ $order['payment_status']==='paid'?'bg-emerald-50 text-emerald-800':'bg-amber-50 text-amber-800' }} px-2.5 py-1 text-[11px] font-bold">{{ ucfirst($order['payment_status']) }}</span></div></div>
<div class="mt-4 divide-y divide-slate-100">@foreach($itemsByOrder[$order['id']] ?? [] as $item)<div class="flex justify-between gap-3 py-2 text-sm"><span class="min-w-0">{{ $item['product_name'] }} <span class="text-slate-400">× {{ $item['quantity'] }}</span></span><strong class="shrink-0">{{ $order['currency'] }} {{ number_format((float)$item['line_total'],2) }}</strong></div>@endforeach</div>
<div class="mt-4 rounded-xl bg-slate-50 p-3"><p class="text-xs font-bold uppercase tracking-wide text-slate-500">Delivery details</p><p class="mt-1 text-sm font-semibold">{{ $order['shipping_name'] }} · {{ $order['shipping_phone'] }}</p><p class="text-sm text-slate-600">{{ $order['shipping_address'] }}, {{ $order['shipping_city'] }}, {{ $order['shipping_state'] }}</p></div>
@if(!$reviewsUnavailable && ($order['payment_status'] ?? '')==='paid' && ($order['status'] ?? '')==='delivered')
<section class="mt-4 rounded-2xl border border-violet-100 bg-violet-50/50 p-4">
    <p class="text-xs font-extrabold uppercase tracking-wide text-violet-800">Verified delivery reviews</p>
    <p class="mt-1 text-sm text-slate-600">Buyer: <strong>{{ $buyerNames[$order['customer_id']] ?? 'Veyora buyer' }}</strong></p>
    @if(isset($receivedReviewsByOrder[$order['id']]))
        @php($buyerReview = $receivedReviewsByOrder[$order['id']])
        <div class="mt-3 rounded-xl bg-white p-3">
            <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-bold">{{ $buyerReview['reviewer_name'] }}</p><span class="text-lg tracking-wide text-amber-500">{{ str_repeat('★',(int)$buyerReview['rating']) }}<span class="text-slate-300">{{ str_repeat('☆',5-(int)$buyerReview['rating']) }}</span></span></div>
            @if(!empty($buyerReview['review']))<p class="mt-1 text-sm text-slate-600">{{ $buyerReview['review'] }}</p>@endif
        </div>
    @else
        <p class="mt-2 text-xs text-slate-500">No buyer review has been submitted for this order yet.</p>
    @endif
    @if(isset($sellerReviewByOrder[$order['id']]))
        @php($ownReview = $sellerReviewByOrder[$order['id']])
        <p class="mt-3 text-sm font-semibold text-emerald-800">You rated this buyer: <span class="text-amber-500">{{ str_repeat('★',(int)$ownReview['rating']) }}<span class="text-slate-300">{{ str_repeat('☆',5-(int)$ownReview['rating']) }}</span></span></p>
    @else
        <form method="POST" action="{{ route('supplier.orders.reviews.buyer',$order['id']) }}" class="mt-3 space-y-3">
            @csrf
            <p class="text-xs font-bold text-slate-700">Rate this buyer from 1 to 5 stars</p>
            <div data-star-picker class="flex gap-1">
                <input type="hidden" name="rating" value="" required>
                @for($star=1;$star<=5;$star++)<button type="button" data-value="{{ $star }}" aria-label="{{ $star }} star{{ $star===1?'':'s' }}" onclick="const g=this.parentElement;g.querySelector('input[name=rating]').value=this.dataset.value;g.querySelectorAll('button[data-value]').forEach(b=>{const on=Number(b.dataset.value)<=Number(this.dataset.value);b.classList.toggle('text-amber-400',on);b.classList.toggle('text-slate-300',!on)});" class="text-3xl leading-none text-slate-300 transition hover:scale-110">★</button>@endfor
            </div>
            <label class="block text-xs font-semibold text-slate-600">Feedback (optional)<textarea name="review" rows="2" maxlength="2000" placeholder="Share your experience with this buyer..." class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm"></textarea></label>
            <button class="rounded-full bg-violet-700 px-5 py-2.5 text-sm font-bold text-white">Submit buyer review</button>
        </form>
    @endif
</section>
@endif
@forelse($shipmentsByOrder[$order['id']] ?? [] as $shipment)<form method="POST" action="{{ route('supplier.shipments.update',$shipment['id']) }}" class="mt-4 rounded-xl border border-emerald-100 p-3 sm:p-4">@csrf @method('PATCH')<div class="mb-3 flex items-center justify-between gap-2"><h3 class="text-sm font-black">Shipment tracking</h3><span class="text-xs font-bold text-emerald-800">{{ str_replace('_',' ',ucfirst($shipment['status'])) }}</span></div><div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-semibold text-slate-600">Carrier<input name="carrier" value="{{ $shipment['carrier'] }}" placeholder="DHL, GIG Logistics..." class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-slate-600">Tracking number<input name="tracking_number" value="{{ $shipment['tracking_number'] }}" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-slate-600">Tracking URL<input name="tracking_url" type="url" value="{{ $shipment['tracking_url'] }}" placeholder="https://..." class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-slate-600">Estimated delivery<input name="estimated_delivery_at" type="date" value="{{ $shipment['estimated_delivery_at'] ? substr($shipment['estimated_delivery_at'],0,10) : '' }}" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-slate-600 sm:col-span-2">Shipment status<select name="status" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">@foreach(['pending','ready_for_pickup','picked_up','in_transit','out_for_delivery','delivered','failed','returned'] as $status)<option value="{{ $status }}" @selected($shipment['status']===$status)>{{ str_replace('_',' ',ucfirst($status)) }}</option>@endforeach</select></label><label class="text-xs font-semibold text-slate-600 sm:col-span-2">Notes<textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">{{ $shipment['notes'] }}</textarea></label></div><button class="mt-3 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white">Save tracking update</button></form>@empty<p class="mt-4 rounded-xl border border-dashed border-slate-200 p-3 text-xs text-slate-500">No shipment has been assigned to this order yet. Contact marketplace support if dispatch is ready.</p>@endforelse
</article>@empty<div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">You do not have any orders yet.</div>@endforelse</div>
@endsection
