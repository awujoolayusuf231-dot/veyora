@extends('layout')
@section('title','Add manual product — Veyora Admin')
@section('content')
<section class="mx-auto max-w-4xl px-4 py-10 sm:px-6">
    <a href="{{ route('admin.products') }}" class="text-sm font-bold text-emerald-800">← Back to product management</a>
    <div class="mt-5 max-w-2xl">
        <p class="eyebrow">VEYORA / MANUAL CATALOGUE</p>
        <h1 class="mt-2 text-3xl font-black text-slate-900">Add a manual product.</h1>
        <p class="mt-2 text-sm text-slate-500">Create a product you source or manage yourself. You control its retail price and available stock.</p>
    </div>
    @if($errors->any())<div class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('admin.products.store') }}" enctype="multipart/form-data" class="mt-7 grid gap-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        @csrf
        <label class="block text-sm font-semibold text-slate-700">Product name<input name="name" required maxlength="190" value="{{ old('name') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="e.g. Premium leather backpack"></label>
        <label class="block text-sm font-semibold text-slate-700">Product description<textarea name="description" rows="5" maxlength="8000" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="Describe the product, key features and what customers receive.">{{ old('description') }}</textarea></label>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm font-semibold text-slate-700">Retail price (NGN)<input type="number" name="price" required min="1" step="0.01" value="{{ old('price') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="15000"></label>
            <label class="block text-sm font-semibold text-slate-700">Available stock quantity<input type="number" name="stock_quantity" required min="0" step="1" value="{{ old('stock_quantity',1) }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="10"></label>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm font-semibold text-slate-700">Category<select name="category_id" class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-4 py-3"><option value="">Choose category</option>@foreach($categories as $category)<option value="{{ $category['id'] }}" @selected((string)old('category_id')===(string)$category['id'])>{{ $category['name'] }}</option>@endforeach</select></label>
            <label class="block text-sm font-semibold text-slate-700">Product origin country<input name="origin_country" required maxlength="100" value="{{ old('origin_country','Nigeria') }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="Nigeria, China, UK..."></label>
        </div>
        <label class="block text-sm font-semibold text-slate-700">Product image URLs (one URL per line)<textarea name="image_urls" rows="4" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="https://image-one.jpg&#10;https://image-two.jpg">{{ old('image_urls') }}</textarea><span class="text-xs font-normal text-slate-500">First image is the main product image; remaining images appear in the gallery.</span></label><label class="block text-sm font-semibold text-slate-700">Upload product images<input type="file" name="images[]" multiple accept="image/*" class="mt-2 block w-full rounded-xl border border-slate-300 px-4 py-3"><span class="text-xs font-normal text-slate-500">Up to 10 images, maximum 5 MB each.</span></label>\n        <label class="block text-sm font-semibold text-slate-700">Size / colour / other options<textarea name="variant_lines" rows="3" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="Size: Small, Medium, Large&#10;Colour: Black, Brown">{{ old('variant_lines') }}</textarea><span class="text-xs font-normal text-slate-500">One option group per line.</span></label>
        <label class="block text-sm font-semibold text-slate-700">Legacy product shipping value (not multiplied by quantity)<input type="number" name="shipping_fee_ngn" min="0" step="0.01" value="{{ old('shipping_fee_ngn',0) }}" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="0"></label>
        <label class="block text-sm font-semibold text-slate-700">Shipping information<textarea name="shipping_info" rows="2" maxlength="2000" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="Delivery estimate, dispatch location or shipping terms">{{ old('shipping_info') }}</textarea></label>
        <label class="block text-sm font-semibold text-slate-700">Listing status<select name="status" class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-4 py-3"><option value="draft" @selected(old('status','draft')==='draft')>Save as draft</option><option value="active" @selected(old('status')==='active')>Publish now</option></select></label>
        <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5"><button class="rounded-full bg-emerald-800 px-7 py-3 font-bold text-white">Save manual product ↗</button><a href="{{ route('admin.products') }}" class="text-sm font-semibold text-slate-500">Cancel</a></div>
    </form>
</section>
@endsection
