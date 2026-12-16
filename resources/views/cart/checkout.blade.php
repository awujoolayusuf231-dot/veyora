@extends('layout')
@section('title','Checkout')
@section('content')
@php($subtotal = array_sum(array_map(fn($i)=>$i['price']*$i['quantity'],$cart)))
@php($firstShippingOption = $shippingQuote['options'][0] ?? [])
<section class="mx-auto max-w-6xl">
    <h1 class="text-3xl font-black tracking-tight sm:text-4xl">Checkout</h1>
    <p class="mt-2 text-slate-500">Enter your delivery destination to see available delivery options. For Veyora manual products, you pay for the product online and pay delivery to the logistics provider when your package arrives.</p>
    @if($errors->any())<div class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>@endif
    <div class="mt-8 grid gap-8 lg:grid-cols-[1fr_340px]">
        <div class="space-y-6">
            <form method="POST" action="{{ route('checkout.shipping-quote') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                @csrf
                <div><p class="text-xs font-extrabold uppercase tracking-widest text-emerald-700">Step 1</p><h2 class="mt-1 text-xl font-black">Delivery details</h2></div>
                <label class="block text-sm font-semibold">Recipient name<input name="shipping_name" required value="{{ old('shipping_name',$shippingDetails['shipping_name'] ?? session('supabase.profile.full_name')) }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
                <label class="block text-sm font-semibold">Phone number<input name="shipping_phone" required value="{{ old('shipping_phone',$shippingDetails['shipping_phone'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
                <label class="block text-sm font-semibold">Delivery address<textarea name="shipping_address" required class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3">{{ old('shipping_address',$shippingDetails['shipping_address'] ?? '') }}</textarea></label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-semibold">City<input name="shipping_city" required value="{{ old('shipping_city',$shippingDetails['shipping_city'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
                    <label class="block text-sm font-semibold">State / Province<input name="shipping_state" required value="{{ old('shipping_state',$shippingDetails['shipping_state'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-semibold">Country<input name="shipping_country" required value="{{ old('shipping_country',$shippingDetails['shipping_country'] ?? 'Nigeria') }}" placeholder="Nigeria" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
                    <label class="block text-sm font-semibold">2-letter country code<input name="shipping_country_code" required minlength="2" maxlength="2" pattern="[A-Za-z]{2}" value="{{ old('shipping_country_code',$shippingDetails['shipping_country_code'] ?? 'NG') }}" placeholder="NG" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 uppercase"></label>
                </div>
                <label class="block text-sm font-semibold">Postal / ZIP code <span class="font-normal text-slate-400">(if applicable)</span><input name="shipping_postal_code" value="{{ old('shipping_postal_code',$shippingDetails['shipping_postal_code'] ?? '') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3"></label>
                <button class="w-full rounded-xl bg-slate-900 px-7 py-3.5 font-bold text-white sm:w-auto">Calculate shipping options</button>
                <p class="text-xs text-slate-500">CJ shipping is calculated against the selected supplier variants and destination. Quotes are valid for 15 minutes.</p>
            </form>

            @if($shippingQuote && (int)($shippingQuote['expires_at'] ?? 0) >= now()->timestamp)
            <form method="POST" action="{{ route('checkout.place') }}" id="veyora-payment-form" class="rounded-2xl border border-emerald-200 bg-white p-4 sm:p-6 shadow-sm">
                @csrf
                <p class="text-xs font-extrabold uppercase tracking-widest text-emerald-700">Step 2</p>
                <h2 class="mt-1 text-xl font-black">Choose delivery method</h2>
                <div class="mt-4 space-y-3">
                    @foreach($shippingQuote['options'] as $option)
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 hover:border-emerald-500">
                        <input type="radio" name="shipping_method" value="{{ $option['key'] }}" required class="mt-1" data-pay-now-shipping="{{ (float)($option['pay_now_shipping_fee_ngn'] ?? $option['shipping_fee_ngn']) }}" data-delivery-on-arrival="{{ (float)($option['delivery_fee_on_arrival_ngn'] ?? 0) }}" data-fee-confirmation-required="{{ !empty($option['delivery_fee_confirmation_required']) ? '1' : '0' }}" @checked($loop->first)>
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold">{{ $option['name'] }}</span>
                            <span class="mt-1 block text-xs text-slate-500">{{ $option['estimate'] ?? 'Delivery estimate unavailable' }}</span>
                            @if((float)($option['pay_now_shipping_fee_ngn'] ?? $option['shipping_fee_ngn']) > 0)
                                <span class="mt-2 block text-xs font-semibold text-slate-700">Prepaid freight: ₦{{ number_format((float)($option['pay_now_shipping_fee_ngn'] ?? $option['shipping_fee_ngn']),2) }} — included in Paystack payment</span>
                            @endif
                            @if((float)($option['delivery_fee_on_arrival_ngn'] ?? 0) > 0)
                                <span class="mt-1 block text-xs font-semibold text-emerald-700">Delivery fee on arrival: ₦{{ number_format((float)$option['delivery_fee_on_arrival_ngn'],2) }} — pay the courier when delivered</span>
                            @elseif(!empty($option['delivery_fee_confirmation_required']))
                                <span class="mt-1 block text-xs font-semibold text-amber-700">Delivery fee: to be confirmed by Veyora logistics. We will call you before dispatch; no flat ₦5,000 fee is added.</span>
                            @endif
                            <span class="mt-1 block text-xs text-slate-500">{{ $option['payment_timing'] ?? 'Delivery payment timing is confirmed by the logistics provider.' }}</span>
                        </span>
                        @if(!empty($option['delivery_fee_confirmation_required']) && (float)($option['pay_now_shipping_fee_ngn'] ?? 0) <= 0)
                            <b class="whitespace-nowrap text-right text-xs text-amber-700">Confirm with logistics</b>
                        @else
                            <b class="whitespace-nowrap text-sm text-slate-800">₦{{ number_format((float)($option['pay_now_shipping_fee_ngn'] ?? $option['shipping_fee_ngn']),2) }}</b>
                        @endif
                    </label>
                    @endforeach
                </div>
                <div class="mt-5 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                    <div class="flex items-center justify-between gap-4 text-sm"><span class="font-semibold text-slate-600">Pay online now</span><strong id="veyora-pay-now-total" class="text-lg font-black text-emerald-900">₦{{ number_format($subtotal + (float)($firstShippingOption['pay_now_shipping_fee_ngn'] ?? $firstShippingOption['shipping_fee_ngn'] ?? 0), 2) }}</strong></div>
                    <div class="mt-2 flex items-center justify-between gap-4 text-sm"><span class="text-slate-500">Delivery fee on arrival</span><strong id="veyora-arrival-total" class="text-right font-bold text-slate-800">@if(!empty($firstShippingOption['delivery_fee_confirmation_required']))To be confirmed by logistics@else₦{{ number_format((float)($firstShippingOption['delivery_fee_on_arrival_ngn'] ?? 0), 2) }}@endif</strong></div>
                    <p class="mt-2 text-xs leading-5 text-slate-500">Only the online amount is charged by Paystack. If logistics confirmation is required, our team will call you to agree the delivery fee before dispatch. No estimated fee is added to your order total.</p>
                </div>
                <div class="mt-5 space-y-2 border-t border-slate-100 pt-4 text-sm">
                    <div class="flex justify-between"><span class="text-slate-500">Items subtotal</span><b>₦{{ number_format($subtotal,2) }}</b></div>
                    <p class="text-xs font-semibold text-emerald-700">Paystack charges the product subtotal plus any supplier freight marked as prepaid. For Ibadan, the ₦2,500 delivery fee is paid on arrival. For other Nigerian destinations, Veyora logistics will call to agree the delivery fee before dispatch.</p>
                    <p class="text-xs text-slate-500">For mixed carts, CJ supplier freight may be prepaid while local delivery for manual products is confirmed separately with you. No flat ₦5,000 domestic fee is added automatically.</p>
                </div>
                <button type="submit" id="veyora-pay-button" class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-800 px-7 py-4 font-bold text-white shadow-sm transition hover:bg-emerald-900 disabled:cursor-wait disabled:opacity-70"><span>Continue to secure payment</span><span aria-hidden="true">→</span></button>
                <p class="mt-3 text-center text-xs text-slate-500">Your order is protected against duplicate checkout submissions. You will return to your order confirmation after Paystack verifies payment.</p>
            </form>
            @elseif($shippingQuote)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">Your shipping quote has expired. Recalculate it to continue.</div>
            @else
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">Calculate shipping first. You will then see which amount is paid online and which delivery fee is paid to the courier on arrival.</div>
            @endif
        </div>
        <aside class="h-fit rounded-2xl bg-white p-5 sm:p-6">
            <h2 class="text-xl font-black">Your items</h2>
            @foreach($cart as $item)
                <div class="mt-4 flex justify-between gap-3 text-sm"><span>{{ $item['name'] }} × {{ $item['quantity'] }}@if(!empty($item['selected_variant_name']))<small class="block text-slate-500">{{ $item['selected_variant_name'] }}</small>@endif</span><b class="whitespace-nowrap">₦{{ number_format($item['price']*$item['quantity'],2) }}</b></div>
            @endforeach
            <div class="mt-5 flex justify-between border-t pt-4 font-black"><span>Subtotal</span><span>₦{{ number_format($subtotal,2) }}</span></div>
            @if($shippingQuote && (int)($shippingQuote['expires_at'] ?? 0) >= now()->timestamp)
                <p class="mt-2 text-xs text-slate-500">Select a delivery option to see the final Paystack amount and any delivery fee payable on arrival.</p>
            @endif
            @if($shippingQuote && (int)($shippingQuote['expires_at'] ?? 0) >= now()->timestamp)<p class="mt-2 text-xs text-emerald-700">Shipping options calculated and ready for selection.</p>@else<p class="mt-2 text-xs text-slate-500">Shipping will appear after you calculate options.</p>@endif
        </aside>
    </div>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('veyora-payment-form');
    const button = document.getElementById('veyora-pay-button');
    if (!form || !button) return;
    const money = (amount) => new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 2 }).format(amount);
    const updateSummary = () => {
        const selected = form.querySelector('input[name="shipping_method"]:checked');
        if (!selected) return;
        const payNow = document.getElementById('veyora-pay-now-total');
        const onArrival = document.getElementById('veyora-arrival-total');
        if (payNow) payNow.textContent = money({{ $subtotal }} + Number(selected.dataset.payNowShipping || 0));
        if (onArrival) onArrival.textContent = selected.dataset.feeConfirmationRequired === '1'
            ? 'To be confirmed by logistics'
            : money(Number(selected.dataset.deliveryOnArrival || 0));
    };
    form.querySelectorAll('input[name="shipping_method"]').forEach((radio) => radio.addEventListener('change', updateSummary));
    updateSummary();
    form.addEventListener('submit', function (event) {
        if (form.dataset.submitting === 'true') { event.preventDefault(); return; }
        form.dataset.submitting = 'true';
        button.disabled = true;
        button.querySelector('span').textContent = 'Preparing secure payment…';
    });
});
</script>
@endsection
