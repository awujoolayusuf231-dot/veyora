<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use RuntimeException;
use Illuminate\Support\Facades\Storage;

class SupplierProductController extends Controller
{
    private function token(): string { return (string) session('supabase.access_token'); }
    private function ownerId(): string { return (string) session('supabase.user.id'); }


    private function subscriptionCapacity(SupabaseData $db): ?\Illuminate\Http\RedirectResponse
    {
        $subscriptions = $db->adminSelect('seller_subscriptions', [
            'select'=>'id,plan_id,current_period_end,grace_until',
            'supplier_id'=>'eq.'.$this->ownerId(),
            'status'=>'in.(active,past_due)',
            'order'=>'current_period_end.desc',
            'limit'=>10,
        ]);
        $subscription = collect($subscriptions)->first(fn($item) =>
            (!empty($item['current_period_end']) && \Illuminate\Support\Carbon::parse($item['current_period_end'])->isFuture())
            || (!empty($item['grace_until']) && \Illuminate\Support\Carbon::parse($item['grace_until'])->isFuture())
        );
        if (!$subscription) return redirect()->route('supplier.subscription')->withErrors(['subscription'=>'Choose an active seller membership before adding more product listings.']);

        $plans = $db->adminSelect('seller_subscription_plans', ['select'=>'product_limit','id'=>'eq.'.$subscription['plan_id'],'limit'=>1]);
        $limit = (int)($plans[0]['product_limit'] ?? 0);
        $products = $db->select('products', ['select'=>'id','supplier_id'=>'eq.'.$this->ownerId(),'status'=>'neq.archived','limit'=>10000], $this->token());
        if ($limit < 1 || count($products) >= $limit) {
            return redirect()->route('supplier.subscription')->withErrors(['subscription'=>'You have reached your current plan product limit. Upgrade your plan to add more listings.']);
        }
        return null;
    }

    private function gallery(Request $request, array $data): array
    {
        $imageUrls = array_key_exists('image_urls', $data)
            ? (string) ($data['image_urls'] ?? '')
            : implode("\n", $data['existing_image_urls'] ?? []);
        $lines = preg_split('/\\r\\n|\\r|\\n/', $imageUrls) ?: [];
        $urls = array_values(array_filter(
            array_map('trim', $lines),
            fn ($url) => $this->isSafeImageUrl($url)
        ));
        foreach ($request->file('images', []) as $file) { $path = $file->store('products', 'public'); $urls[] = Storage::disk('public')->url($path); }
        return array_values(array_unique($urls));
    }

    private function existingGallery(array $product): array
    {
        $gallery = $product['gallery_images'] ?? [];
        if (is_string($gallery)) {
            $gallery = json_decode($gallery, true);
        }
        if (!is_array($gallery)) {
            $gallery = [];
        }
        $gallery = array_values(array_filter(
            $gallery,
            fn ($url) => is_string($url) && $this->isSafeImageUrl($url)
        ));

        if (!$gallery && is_string($product['image_url'] ?? null) && $this->isSafeImageUrl($product['image_url'])) {
            return [$product['image_url']];
        }

        return $gallery;
    }

    private function isSafeImageUrl(string $url): bool
    {
        if (str_starts_with($url, '/storage/') && !str_starts_with($url, '//')) {
            return !str_contains($url, '\\')
                && !preg_match('~(?:^|/)\.\.(?:/|$)~', $url);
        }

        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && isset($parts['host'])
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    private function variants(array $data): array
    {
        $variants = [];
        foreach (preg_split('/\\r\\n|\\r|\\n/', (string) ($data['variant_lines'] ?? '')) as $line) {
            if (!str_contains($line, ':')) continue;
            [$name, $values] = array_map('trim', explode(':', $line, 2));
            $options = array_values(array_filter(array_map('trim', explode(',', $values))));
            if ($name !== '' && $options) $variants[] = ['name'=>$name, 'options'=>$options];
        }
        return $variants;
    }

    public function index(SupabaseData $db): View
    {
        $products = $db->select('products', ['select'=>'*','supplier_id'=>'eq.'.$this->ownerId(),'order'=>'created_at.desc'], $this->token());
        $profiles = $db->select('supplier_profiles', [
            'select'=>'id,business_name',
            'id'=>'eq.'.$this->ownerId(),
            'limit'=>1,
        ], $this->token());
        $storeProfile = $profiles[0] ?? [];
        $storeUrl = !empty($storeProfile['id'])
            ? route('stores.show', [
                'supplierId'=>$storeProfile['id'],
                'slug'=>Str::slug((string) ($storeProfile['business_name'] ?? 'my-store')) ?: 'my-store',
            ])
            : null;
        return view('supplier.products', compact('products', 'storeUrl'));
    }

    public function create(SupabaseData $db): View|\Illuminate\Http\RedirectResponse
    {
        if ($redirect = $this->subscriptionCapacity($db)) return $redirect;
        return view('supplier.product-create', ['categories'=>$db->select('categories',['select'=>'id,name','order'=>'name.asc'])]);
    }

    public function store(Request $request, SupabaseData $db): RedirectResponse
    {
        if ($redirect = $this->subscriptionCapacity($db)) return $redirect;
        $data = $request->validate([
            'name'=>'required|string|max:180','description'=>'nullable|string|max:5000',
            'price'=>'required|numeric|min:1','stock_quantity'=>'required|integer|min:0',
            'category_id'=>'nullable|integer','origin_country'=>'required|string|max:100',
            'shipping_info'=>'nullable|string|max:1000','shipping_fee_ngn'=>'nullable|numeric|min:0|max:1000000000','image_urls'=>'nullable|string|max:12000',
            'variant_lines'=>'nullable|string|max:4000',
            'images'=>'nullable|array|max:10','images.*'=>'image|max:5120',
        ]);
        $gallery = $this->gallery($request, $data);
        $saveAsDraft = $request->boolean('save_as_draft');
        if (!$saveAsDraft && (int) $data['stock_quantity'] < 1) {
            return back()->withInput()->withErrors(['stock_quantity'=>'Add at least one item before publishing.']);
        }
        if (!$saveAsDraft && !$gallery) {
            return back()->withInput()->withErrors(['images'=>'Add at least one valid product image before publishing.']);
        }
        $variants = $this->variants($data);
        $slug = Str::slug($data['name']).'-'.Str::lower(Str::random(5));
        try {
            $db->insert('products', [
                'supplier_id'=>$this->ownerId(),'name'=>$data['name'],'slug'=>$slug,
                'description'=>$data['description'] ?? null,'price'=>$data['price'],
                'stock_quantity'=>$data['stock_quantity'],'category_id'=>$data['category_id'] ?? null,
                'image_url'=>$gallery[0] ?? null,'gallery_images'=>$gallery,'manual_variants'=>$variants,
                'origin_country'=>$data['origin_country'],'shipping_info'=>$data['shipping_info'] ?? null,'shipping_fee_ngn'=>round((float)($data['shipping_fee_ngn'] ?? 0),2),
                'source_provider'=>'manual','currency'=>'NGN','status'=>$saveAsDraft ? 'draft' : 'active',
            ], $this->token());
            return redirect()->route('supplier.products')->with('status', $saveAsDraft
                ? 'Product saved as a draft. Publish it whenever you are ready.'
                : 'Your product is live on Veyora. Customers can now discover and order it.');
        } catch (RuntimeException $e) { return back()->withInput()->withErrors(['product'=>$e->getMessage()]); }
    }

    public function edit(string $id, SupabaseData $db): View
    {
        $rows = $db->select('products',['select'=>'*','id'=>'eq.'.$id,'supplier_id'=>'eq.'.$this->ownerId(),'source_provider'=>'eq.manual','limit'=>1],$this->token());
        abort_unless($rows,404);
        $product = $rows[0];
        $gallery = $this->existingGallery($product);
        $variants = $product['manual_variants'] ?? [];
        if (is_string($variants)) $variants = json_decode($variants,true) ?: [];
        $product['image_urls_text'] = implode("\n",$gallery);
        $product['variant_lines_text'] = implode("\n",array_map(fn($v)=>($v['name'] ?? 'Option').': '.implode(', ',$v['options'] ?? []),$variants));
        return view('supplier.product-edit',['product'=>$product,'categories'=>$db->select('categories',['select'=>'id,name','order'=>'name.asc'])]);
    }

    public function update(Request $request, string $id, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'name'=>'required|string|max:180','description'=>'nullable|string|max:5000',
            'price'=>'required|numeric|min:1','stock_quantity'=>'required|integer|min:0',
            'category_id'=>'nullable|integer','origin_country'=>'required|string|max:100',
            'shipping_info'=>'nullable|string|max:1000','image_urls'=>'nullable|string|max:12000',
            'variant_lines'=>'nullable|string|max:4000',
            'images'=>'nullable|array|max:10','images.*'=>'image|max:5120',
        ]);
        try {
            $owned = $db->select('products',['select'=>'id,image_url,gallery_images','id'=>'eq.'.$id,'supplier_id'=>'eq.'.$this->ownerId(),'source_provider'=>'eq.manual','limit'=>1],$this->token());
            abort_unless($owned,404);
            if (!$request->exists('image_urls')) {
                $data['existing_image_urls'] = $this->existingGallery($owned[0]);
            }
            $gallery = $this->gallery($request, $data);
            $db->update('products',['id'=>'eq.'.$id,'supplier_id'=>'eq.'.$this->ownerId()],[
                'name'=>$data['name'],'description'=>$data['description'] ?? null,'price'=>$data['price'],
                'stock_quantity'=>$data['stock_quantity'],'category_id'=>$data['category_id'] ?? null,
                'image_url'=>$gallery[0] ?? null,'gallery_images'=>$gallery,'manual_variants'=>$this->variants($data),
                'origin_country'=>$data['origin_country'],'shipping_info'=>$data['shipping_info'] ?? null,
                'updated_at'=>now()->toIso8601String(),
            ],$this->token());
            return redirect()->route('supplier.products')->with('status','Your product listing has been updated.');
        } catch (RuntimeException $e) { return back()->withInput()->withErrors(['product'=>$e->getMessage()]); }
    }
}
