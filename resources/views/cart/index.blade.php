@extends('layout')
@section('title','Your cart')
@section('content')
<h1 class="text-3xl font-black tracking-tight sm:text-4xl">Your cart</h1>
<p class="mt-2 text-slate-500">Review your items before checkout.</p>
@if(!$cart)
    <div class="mt-8 rounded-3xl bg-white p-12 text-center">
        <p class="text-xl font-bold">Your cart is empty.</p>
        <a href="{{ route('products.index') }}" class="mt-5 inline-block rounded-full bg-emerald-700 px-6 py-3 font-bold text-white">Start shopping</a>
    </div>
@else
    <div class="mt-8 grid gap-8 lg:grid-cols-[1fr_320px]">
        <div class="space-y-3">
            <form method="POST" action="{{ route('cart.update') }}" class="space-y-3">
                @csrf
                @method('PATCH')
                @foreach($cart as $id=>$item)
                    <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3 sm:flex-nowrap sm:gap-4 sm:p-4">
                        <div class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                            @if($item['image_url'])<img src="{{ $item['image_url'] }}" class="h-full w-full object-cover" alt="{{ $item['name'] }}">@endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('products.show',$item['slug']) }}" class="font-bold">{{ $item['name'] }}</a>
                            <p class="mt-1 text-sm text-slate-500">{{ $item['currency'] }} {{ number_format($item['price'],2) }}</p>
                            @if(!empty($item['selected_variant_name']))<p class="mt-1 text-xs font-semibold text-emerald-800">Option: {{ $item['selected_variant_name'] }}</p>@endif
                        </div>
                        <label class="text-xs font-semibold text-slate-500">Qty
                            <input type="number" name="items[{{ $id }}]" value="{{ $item['quantity'] }}" min="0" max="20" class="ml-1 w-16 rounded-lg border border-slate-300 px-3 py-2">
                        </label>
                        <p class="w-full text-right font-black sm:w-24">{{ $item['currency'] }} {{ number_format($item['price']*$item['quantity'],2) }}</p>
                        <button type="submit" name="remove_item" value="{{ $id }}" class="rounded-full border border-rose-200 px-3 py-2 text-xs font-bold text-rose-700 hover:bg-rose-50" formnovalidate>Remove</button>
                    </div>
                @endforeach
                <div class="flex flex-wrap items-center gap-3">
                    <button class="rounded-full border border-slate-300 px-5 py-2.5 text-sm font-bold">Update quantities</button>
                </div>
            </form>
            <form method="POST" action="{{ route('cart.clear') }}" onsubmit="return confirm('Clear every item from your cart?')">
                @csrf
                <button type="submit" class="text-sm font-bold text-rose-700 underline underline-offset-4">Clear entire cart</button>
            </form>
        </div>
        <aside class="h-fit rounded-2xl bg-white p-6 shadow-sm">
            <h2 class="text-xl font-black">Order summary</h2>
            <div class="mt-5 flex justify-between text-sm"><span class="text-slate-500">Subtotal</span><b>₦{{ number_format(array_sum(array_map(fn($i)=>$i['price']*$i['quantity'],$cart)),2) }}</b></div>
            <p class="mt-2 text-xs text-slate-500">Choose your destination at checkout to calculate available delivery methods and charges.</p>
            <a href="{{ route('checkout') }}" class="mt-6 block rounded-full bg-emerald-700 px-5 py-3 text-center font-bold text-white">Continue to checkout</a>
        </aside>
    </div>
@endif
@endsection
