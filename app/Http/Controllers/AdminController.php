<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use App\Services\CJdropshipping;
use App\Services\NotificationService;
use App\Services\SupabaseApiException;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Str;
use RuntimeException;
use Illuminate\Support\Facades\Storage;

class AdminController extends Controller
{
    private function token(): string { return (string) session('supabase.access_token'); }

    public function index(SupabaseData $db): View
    {
        $token = $this->token();
        $products = $db->select('products', ['select'=>'id,status','limit'=>1000], $token);
        $suppliers = $db->select('supplier_profiles', ['select'=>'id,verification_status','limit'=>1000], $token);
        $orders = $db->select('orders', ['select'=>'id,status,payment_status,total,currency','order'=>'created_at.desc','limit'=>1000], $token);
        $stats = [
            'products' => count($products),
            'pending_products' => count(array_filter($products, fn($p) => ($p['status'] ?? '') === 'draft')),
            'suppliers' => count($suppliers),
            'pending_suppliers' => count(array_filter($suppliers, fn($s) => ($s['verification_status'] ?? '') === 'pending')),
            'orders' => count($orders),
            'paid_orders' => count(array_filter($orders, fn($o) => ($o['payment_status'] ?? '') === 'paid')),
            'gross_sales' => array_sum(array_map(fn($o) => ($o['payment_status'] ?? '') === 'paid' ? (float)($o['total'] ?? 0) : 0, $orders)),
        ];
        return view('admin.dashboard', compact('stats'));
    }


    public function subscriptionPlans(SupabaseData $db): View
    {
        $plans = $db->adminSelect('seller_subscription_plans', ['select'=>'*','order'=>'sort_order.asc']);
        $subscriptions = $db->adminSelect('seller_subscriptions', ['select'=>'id,supplier_id,plan_id,status,amount_ngn,current_period_end,auto_renew,created_at','order'=>'created_at.desc','limit'=>300]);
        return view('admin.subscription-plans', compact('plans','subscriptions'));
    }

    public function updateSubscriptionPlan(Request $request, string $id, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'name'=>'required|string|max:80',
            'description'=>'nullable|string|max:500',
            'amount_ngn'=>'required|numeric|min:100|max:1000000',
            'product_limit'=>'required|integer|min:1|max:100000',
            'featured_products'=>'required|integer|min:0|max:10000',
            'analytics_enabled'=>'nullable|boolean',
            'priority_support'=>'nullable|boolean',
            'active'=>'nullable|boolean',
            'sort_order'=>'required|integer|min:0|max:100',
        ]);
        try {
            $rows = $db->adminSelect('seller_subscription_plans', ['select'=>'id,code,amount_ngn,paystack_plan_code','id'=>'eq.'.$id,'limit'=>1]);
            $plan = $rows[0] ?? null;
            abort_unless($plan,404);
            $amountChanged = round((float)$plan['amount_ngn'],2) !== round((float)$data['amount_ngn'],2);
            $update = [
                'name'=>$data['name'],
                'description'=>$data['description'] ?? null,
                'amount_ngn'=>round((float)$data['amount_ngn'],2),
                'product_limit'=>(int)$data['product_limit'],
                'featured_products'=>(int)$data['featured_products'],
                'analytics_enabled'=>$request->boolean('analytics_enabled'),
                'priority_support'=>$request->boolean('priority_support'),
                'active'=>$request->boolean('active'),
                'sort_order'=>(int)$data['sort_order'],
                'updated_at'=>now()->toIso8601String(),
            ];
            // Paystack plan amounts are immutable. A changed price creates a new provider plan at the next checkout.
            if ($amountChanged) $update['paystack_plan_code'] = null;
            $db->adminUpdate('seller_subscription_plans', ['id'=>'eq.'.$id], $update);
            return back()->with('status','Subscription plan updated. Existing subscribers keep their current Paystack plan and renewal price. The new price applies to new subscriptions; migrate existing subscribers separately if you want to change their renewal price.');
        } catch (RuntimeException $e) { return back()->withErrors(['subscriptions'=>$e->getMessage()]); }
    }

    public function products(SupabaseData $db): View
    {
        $products = $db->select('products', ['select'=>'id,name,slug,price,currency,stock_quantity,status,origin_country,image_url,created_at,supplier_id,source_provider,source_sku,source_price,source_currency,source_exchange_rate,source_cost_ngn,markup_amount_ngn,source_variant_count,source_variant_data,shipping_fee_ngn','order'=>'created_at.desc','limit'=>200], $this->token());
        return view('admin.products', compact('products'));
    }

    public function createProduct(SupabaseData $db): View
    {
        $categories = $db->select('categories', ['select'=>'id,name','order'=>'name.asc','limit'=>500], $this->token());
        return view('admin.product-create', compact('categories'));
    }

    public function storeProduct(Request $request, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'name'=>'required|string|max:190',
            'description'=>'nullable|string|max:8000',
            'price'=>'required|numeric|min:1|max:1000000000',
            'stock_quantity'=>'required|integer|min:0|max:1000000000',
            'category_id'=>'nullable|integer',
            'image_url'=>'nullable|url|max:2000',
            'image_urls'=>'nullable|string|max:12000',
            'variant_lines'=>'nullable|string|max:4000',
            'images'=>'nullable|array|max:10','images.*'=>'image|max:5120',
            'origin_country'=>'required|string|max:100',
            'shipping_info'=>'nullable|string|max:2000',
            'shipping_fee_ngn'=>'nullable|numeric|min:0|max:1000000000',
            'status'=>'required|in:draft,active',
        ]);
        try {
            if ($data['status'] === 'active' && (int) $data['stock_quantity'] < 1) {
                return back()->withInput()->withErrors(['stock_quantity'=>'Add at least one item before publishing.']);
            }
            $baseSlug = Str::slug($data['name']);
            $slug = $baseSlug ?: 'product';
            $suffix = 1;
            while ($db->select('products', ['select'=>'id','slug'=>'eq.'.$slug,'limit'=>1], $this->token())) {
                $slug = $baseSlug.'-'.$suffix++;
            }
            $gallery = array_values(array_unique(array_filter(array_map('trim', preg_split('/\\r\\n|\\r|\\n/', (string)($data['image_urls'] ?? ''))), fn($url)=>filter_var($url,FILTER_VALIDATE_URL))));
            $manualVariants = [];
            foreach (preg_split('/\\r\\n|\\r|\\n/', (string)($data['variant_lines'] ?? '')) as $line) {
                if (!str_contains($line, ':')) continue;
                [$group,$values] = array_map('trim', explode(':',$line,2));
                $options = array_values(array_filter(array_map('trim', explode(',',$values))));
                if ($group !== '' && $options) $manualVariants[] = ['name'=>$group,'options'=>$options];
            }
            foreach ($request->file('images', []) as $file) { $path = $file->store('products', 'public'); $gallery[] = Storage::disk('public')->url($path); }
            $payload = [
                'name'=>$data['name'], 'slug'=>$slug, 'description'=>$data['description'] ?? '',
                'price'=>round((float)$data['price'], 2), 'currency'=>'NGN',
                'stock_quantity'=>(int)$data['stock_quantity'], 'category_id'=>$data['category_id'] ?? null,
                'image_url'=>$gallery[0] ?? ($data['image_url'] ?? null), 'gallery_images'=>$gallery, 'manual_variants'=>$manualVariants, 'origin_country'=>$data['origin_country'],
                'shipping_info'=>$data['shipping_info'] ?? null, 'shipping_fee_ngn'=>round((float)($data['shipping_fee_ngn'] ?? 0),2), 'status'=>$data['status'],
                'source_provider'=>'manual', 'source_currency'=>'NGN',
                'source_variant_count'=>0, 'markup_amount_ngn'=>0,
                'created_at'=>now()->toIso8601String(), 'updated_at'=>now()->toIso8601String(),
            ];
            $db->insert('products', $payload, $this->token());
            return redirect()->route('admin.products')->with('status','Manual product created successfully.');
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['product'=>$e->getMessage()]);
        }
    }

    public function updateProduct(Request $request, string $id, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'status' => 'required|in:active,archived,draft',
            'price' => 'nullable|numeric|min:1',
            'markup_amount_ngn' => 'nullable|numeric|min:0|max:1000000000',
            'stock_quantity' => 'nullable|integer|min:0|max:1000000000',
            'shipping_fee_ngn' => 'nullable|numeric|min:0|max:1000000000',
        ]);
        try {
            if ($data['status'] === 'active') {
                $rows = $db->select('products', ['select'=>'id,stock_quantity,source_variant_count,source_provider','id'=>'eq.'.$id,'limit'=>1], $this->token());
                abort_unless($rows, 404);
                $availableStock = ($rows[0]['source_provider'] ?? 'manual') === 'cj'
                    ? (int) ($rows[0]['stock_quantity'] ?? 0)
                    : (int) ($data['stock_quantity'] ?? $rows[0]['stock_quantity'] ?? 0);
                if (($rows[0]['source_provider'] ?? 'manual') === 'cj' && (int)($rows[0]['source_variant_count'] ?? 0) < 1) {
                    return back()->withErrors(['admin'=>'This CJ product has no selectable supplier variants. Re-sync its supplier data before publishing.']);
                }
                if ($availableStock < 1) {
                    return back()->withErrors(['admin'=>'A product needs available stock before it can be published.']);
                }
            }
            $current = $db->select('products', ['select'=>'id,source_provider,source_price,source_currency,source_exchange_rate,source_cost_ngn,source_variant_data','id'=>'eq.'.$id,'limit'=>1], $this->token());
            abort_unless($current, 404);
            $product = $current[0];
            $update = ['currency'=>'NGN','status'=>$data['status'],'updated_at'=>now()->toIso8601String()];
            if (($product['source_provider'] ?? 'manual') === 'cj') {
                $markup = (float) ($data['markup_amount_ngn'] ?? 0);
                $costNgn = (float) ($product['source_cost_ngn'] ?? 0);
                $update['price'] = round($costNgn + $markup, 2);
                $update['markup_amount_ngn'] = $markup;
                $variants = $product['source_variant_data'] ?? [];
                if (is_string($variants)) $variants = json_decode($variants, true) ?: [];
                if (is_array($variants)) {
                    foreach ($variants as &$variant) {
                        $variantCost = isset($variant['source_cost_ngn'])
                            ? (float)$variant['source_cost_ngn']
                            : round((float)($variant['price_usd'] ?? 0) * (float)($product['source_exchange_rate'] ?? 0), 2);
                        $variant['source_cost_ngn'] = $variantCost;
                        $variant['markup_amount_ngn'] = $markup;
                        $variant['price_ngn'] = round($variantCost + $markup, 2);
                    }
                    unset($variant);
                    $update['source_variant_data'] = $variants;
                }
            } else {
                if (empty($data['price']) || (float) $data['price'] < 1) return back()->withErrors(['price'=>'Enter a valid retail price.']);
                $update['price'] = $data['price'];
                if (array_key_exists('stock_quantity', $data)) {
                    $update['stock_quantity'] = (int) $data['stock_quantity'];
                }
                if (array_key_exists('shipping_fee_ngn', $data)) {
                    $update['shipping_fee_ngn'] = round((float)$data['shipping_fee_ngn'], 2);
                }
            }
            $db->update('products', ['id'=>'eq.'.$id], $update, $this->token());
            return back()->with('status', 'Product listing updated.');
        } catch (RuntimeException $e) { return back()->withErrors(['admin'=>$e->getMessage()]); }
    }

    public function suppliers(SupabaseData $db): View
    {
        $suppliers = $db->select('supplier_profiles', ['select'=>'*','order'=>'created_at.desc','limit'=>200], $this->token());
        return view('admin.suppliers', compact('suppliers'));
    }

    public function updateSupplier(Request $request, string $id, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'verification_status'=>'required|in:verified,rejected,pending',
            'verification_notes'=>'nullable|string|max:2000',
        ]);
        try {
            $rows = $db->adminSelect('supplier_profiles', ['select'=>'id,account_type,legal_name,phone,business_address,identity_document_path,business_document_path','id'=>'eq.'.$id,'limit'=>1]);
            abort_unless($rows, 404);
            $profile = $rows[0];
            $status = $data['verification_status'];
            if ($status === 'verified') {
                $identityPath = (string)($profile['identity_document_path'] ?? '');
                $businessPath = (string)($profile['business_document_path'] ?? '');
                if (empty($profile['legal_name']) || empty($profile['phone']) || empty($profile['business_address'])) {
                    return back()->withErrors(['admin'=>'This seller profile is missing required legal name, phone or operating address details.']);
                }
                if (!$identityPath || !str_starts_with($identityPath, 'supplier-verification/'.$id.'/') || !Storage::disk('local')->exists($identityPath)) {
                    return back()->withErrors(['admin'=>'A valid private identity document is required before verification.']);
                }
                if (($profile['account_type'] ?? 'business') === 'business'
                    && (!$businessPath || !str_starts_with($businessPath, 'supplier-verification/'.$id.'/') || !Storage::disk('local')->exists($businessPath))) {
                    return back()->withErrors(['admin'=>'A valid private business registration document is required before verification.']);
                }
            }
            $db->adminUpdate('supplier_profiles', ['id'=>'eq.'.$id], [
                'verification_status'=>$status,
                'verification_notes'=>$data['verification_notes'] ?? null,
                'verification_reviewed_at'=>in_array($status, ['verified','rejected'], true) ? now()->toIso8601String() : null,
                'verification_reviewed_by'=>in_array($status, ['verified','rejected'], true) ? session('supabase.user.id') : null,
                'updated_at'=>now()->toIso8601String(),
            ]);
            return back()->with('status', 'Seller verification decision saved.');
        } catch (RuntimeException $e) { return back()->withErrors(['admin'=>$e->getMessage()]); }
    }


    public function integrations(): View
    {
        $aliexpress = config('sourcing.aliexpress');
        $cj = config('sourcing.cj');
        $connections = [
            'aliexpress' => [
                'configured' => filled($aliexpress['app_key'] ?? null) && filled($aliexpress['app_secret'] ?? null),
                'label' => 'AliExpress Dropshipping',
                'description' => 'Import product details and variants from AliExpress, then prepare fulfilment through its approved API.',
            ],
            'cj' => [
                'configured' => filled($cj['api_key'] ?? null),
                'label' => 'CJdropshipping',
                'description' => 'Connect CJ catalogue, stock, shipping options, order creation and tracking workflows.',
            ],
        ];
        return view('admin.integrations', compact('connections'));
    }

    public function orders(SupabaseData $db): View
    {
        $orders = $db->select('orders', ['select'=>'*','order'=>'created_at.desc','limit'=>200], $this->token());
        $items = $db->select('order_items', ['select'=>'id,order_id,product_name,quantity,supplier_id,source_provider,supplier_variant_id,source_origin_country_code','limit'=>1000], $this->token());
        $shipments = $db->select('shipments', ['select'=>'id,order_id,supplier_id,carrier,tracking_number,status','limit'=>1000], $this->token());
        $cjOrdersUnavailable = false;
        try {
            $cjOrders = $db->adminSelect('cj_fulfillment_orders', ['select'=>'*','order'=>'created_at.desc','limit'=>1000]);
        } catch (SupabaseApiException $exception) {
            if (! $exception->isMissingTable('cj_fulfillment_orders')) {
                throw $exception;
            }
            $cjOrders = [];
            $cjOrdersUnavailable = true;
        }
        $itemsByOrder = []; foreach ($items as $item) $itemsByOrder[$item['order_id']][] = $item;
        $shipmentsByOrder = []; foreach ($shipments as $shipment) $shipmentsByOrder[$shipment['order_id']][] = $shipment;
        $cjOrdersByOrder = []; foreach ($cjOrders as $cjOrder) $cjOrdersByOrder[$cjOrder['order_id']][] = $cjOrder;
        return view('admin.orders', compact('orders','itemsByOrder','shipmentsByOrder','cjOrdersByOrder','cjOrdersUnavailable'));
    }

    public function inventoryIssues(SupabaseData $db): View
    {
        $issues = $db->adminSelect('inventory_fulfillment_issues', ['select'=>'id,order_id,product_id,product_name,requested_quantity,available_quantity,issue_status,created_at','order'=>'created_at.desc','limit'=>300]);
        return view('admin.inventory-issues', compact('issues'));
    }

    public function createShipment(Request $request, string $orderId, SupabaseData $db, NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id'=>'required|uuid',
            'carrier'=>'nullable|string|max:120',
            'tracking_number'=>'nullable|string|max:180',
            'tracking_url'=>'nullable|url|max:1000',
            'estimated_delivery_at'=>'nullable|date',
            'notes'=>'nullable|string|max:1000',
        ]);
        try {
            $orders = $db->adminSelect('orders', ['select'=>'id,customer_id,order_number,payment_status','id'=>'eq.'.$orderId,'limit'=>1]);
            $order = $orders[0] ?? null;
            abort_unless($order, 404);
            if (($order['payment_status'] ?? '') !== 'paid') {
                return back()->withErrors(['shipment'=>'A supplier shipment can only be assigned after Paystack payment is confirmed.']);
            }

            $items = $db->select('order_items', ['select'=>'id,supplier_id','order_id'=>'eq.'.$orderId,'supplier_id'=>'eq.'.$data['supplier_id'],'limit'=>1], $this->token());
            abort_unless($items, 422, 'The selected supplier has no items in this order.');
            $existing = $db->adminSelect('shipments', ['select'=>'id','order_id'=>'eq.'.$orderId,'supplier_id'=>'eq.'.$data['supplier_id'],'limit'=>1]);
            if ($existing) return back()->withErrors(['shipment'=>'A shipment already exists for this supplier and order.']);

            $db->insert('shipments', [
                'order_id'=>$orderId,
                'supplier_id'=>$data['supplier_id'],
                'carrier'=>$data['carrier'] ?? null,
                'tracking_number'=>$data['tracking_number'] ?? null,
                'tracking_url'=>$data['tracking_url'] ?? null,
                'estimated_delivery_at'=>$data['estimated_delivery_at'] ?? null,
                'notes'=>$data['notes'] ?? null,
                'status'=>'pending',
            ], $this->token());

            $delivery = $notifications->notify(
                (string) $order['customer_id'],
                'Shipment assigned to your order',
                'A delivery partner has been assigned to order '.$order['order_number'].'. Tracking details will appear as soon as they are available.',
                'order',
                route('orders.show', $orderId),
                'shipment-assigned:'.$orderId.':'.$data['supplier_id']
            );
            $status = ($delivery['in_app']['status'] ?? null) === 'created'
                ? 'Shipment assigned and the customer inbox was updated.'
                : 'Shipment assigned, but the in-app notification could not be saved. Check application logs.';

            return back()->with('status', $status);
        } catch (RuntimeException $e) { return back()->withErrors(['shipment'=>$e->getMessage()]); }
    }

    public function createCJOrders(string $id, SupabaseData $db, CJdropshipping $cj): RedirectResponse
    {
        try {
            $orders = $db->adminSelect('orders', ['select'=>'*','id'=>'eq.'.$id,'limit'=>1]);
            $order = $orders[0] ?? null;
            abort_unless($order, 404);
            if (($order['payment_status'] ?? '') !== 'paid') {
                return back()->withErrors(['cj'=>'Only Paystack-paid orders can be sent to CJ.']);
            }

            $items = $db->adminSelect('order_items', ['select'=>'*','order_id'=>'eq.'.$id,'source_provider'=>'eq.cj','limit'=>500]);
            if (!$items) return back()->withErrors(['cj'=>'This order has no CJ-sourced products.']);

            $groups = [];
            foreach ($items as $item) {
                $origin = strtoupper((string)($item['source_origin_country_code'] ?? ''));
                $variant = (string)($item['supplier_variant_id'] ?? '');
                if (!$origin || !preg_match('/^[A-Z]{2}$/', $origin) || !$variant) {
                    return back()->withErrors(['cj'=>'A CJ item is missing its saved warehouse origin or selected variant. New checkout snapshots now save this data; older orders may need manual review.']);
                }
                $groups[$origin][] = $item;
            }

            foreach ($groups as $origin => $groupItems) {
                $existing = $db->adminSelect('cj_fulfillment_orders', ['select'=>'id,status','order_id'=>'eq.'.$id,'origin_country_code'=>'eq.'.$origin,'limit'=>1]);
                if ($existing) {
                    if (in_array($existing[0]['status'], ['created','confirmed','paid','payment_submitting','payment_unknown'], true)) continue;
                    if (in_array($existing[0]['status'], ['creating','failed'], true)) {
                        return back()->withErrors(['cj'=>'A previous CJ create attempt for '.$origin.' is incomplete or failed. Check the CJ account before retrying to avoid duplicate supplier orders.']);
                    }
                }

                $externalNumber = 'VY-'.strtoupper(str_replace('-', '', $id)).'-'.$origin;
                $payload = [
                    'orderNumber'=>$externalNumber,
                    'shippingCountry'=>(string)($order['shipping_country'] ?? 'Nigeria'),
                    'shippingCountryCode'=>strtoupper((string)($order['shipping_country_code'] ?? 'NG')),
                    'shippingProvince'=>(string)($order['shipping_state'] ?? ''),
                    'shippingCity'=>(string)($order['shipping_city'] ?? ''),
                    'shippingPhone'=>(string)($order['shipping_phone'] ?? ''),
                    'shippingCustomerName'=>(string)($order['shipping_name'] ?? ''),
                    'shippingAddress'=>(string)($order['shipping_address'] ?? ''),
                    'shippingZip'=>(string)($order['shipping_postal_code'] ?? ''),
                    'remark'=>'Veyora order '.$order['order_number'],
                    'logisticName'=>(string)($order['shipping_method'] ?? ''),
                    'fromCountryCode'=>$origin,
                    'payType'=>3,
                    'platform'=>'Api',
                    'orderFlow'=>1,
                    'products'=>array_map(static fn($item)=>[
                        'vid'=>(string)$item['supplier_variant_id'],
                        'quantity'=>(int)$item['quantity'],
                        'storeLineItemId'=>(string)$item['id'],
                        'variantOptions'=>(string)($item['selected_variant_name'] ?? ''),
                    ], $groupItems),
                ];
                if (!$payload['shippingProvince'] || !$payload['shippingCity'] || !$payload['shippingAddress'] || !$payload['shippingCustomerName'] || !$payload['logisticName']) {
                    return back()->withErrors(['cj'=>'This order is missing a required delivery field or CJ shipping method. Review the customer address before sending it to CJ.']);
                }

                $row = [
                    'order_id'=>$id,
                    'origin_country_code'=>$origin,
                    'logistic_name'=>$payload['logisticName'],
                    'external_order_number'=>$externalNumber,
                    'status'=>'creating',
                    'request_snapshot'=>$payload,
                    'created_by'=>session('supabase.user.id'),
                    'updated_at'=>now()->toIso8601String(),
                ];
                if ($existing) {
                    $db->adminUpdate('cj_fulfillment_orders', ['id'=>'eq.'.$existing[0]['id']], $row);
                    $fulfillmentId = $existing[0]['id'];
                } else {
                    $created = $db->adminInsert('cj_fulfillment_orders', $row);
                    $fulfillmentId = $created[0]['id'] ?? null;
                }
                if (!$fulfillmentId) throw new RuntimeException('Could not save the CJ fulfilment attempt before contacting CJ.');

                try {
                    $response = $cj->createDropshippingOrder($payload);
                    $cjOrderId = (string)($response['orderId'] ?? '');
                    if (!$cjOrderId) throw new RuntimeException('CJ did not return an order ID. Response: '.json_encode($response));
                    $db->adminUpdate('cj_fulfillment_orders', ['id'=>'eq.'.$fulfillmentId], [
                        'cj_order_id'=>$cjOrderId,
                        'cj_shipment_order_id'=>(string)($response['shipmentOrderId'] ?? $cjOrderId),
                        'supplier_amount_usd'=>isset($response['actualPayment']) ? (float)$response['actualPayment'] : (isset($response['orderAmount']) ? (float)$response['orderAmount'] : null),
                        'supplier_response'=>$response,
                        'status'=>'created',
                        'last_error'=>null,
                        'updated_at'=>now()->toIso8601String(),
                    ]);
                } catch (\Throwable $e) {
                    $db->adminUpdate('cj_fulfillment_orders', ['id'=>'eq.'.$fulfillmentId], ['status'=>'failed','last_error'=>mb_substr($e->getMessage(),0,1000),'updated_at'=>now()->toIso8601String()]);
                    throw $e;
                }
            }

            return back()->with('status','CJ draft order(s) created. No supplier payment has been made. Review the returned CJ amount and use the separate Confirm & pay action only when you approve it.');
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors(['cj'=>$e->getMessage()]);
        }
    }

    public function payCJOrder(string $cjOrderId, SupabaseData $db, CJdropshipping $cj): RedirectResponse
    {
        $paymentStarted = false;
        try {
            $rows = $db->adminSelect('cj_fulfillment_orders', ['select'=>'*','id'=>'eq.'.$cjOrderId,'limit'=>1]);
            $row = $rows[0] ?? null;
            abort_unless($row, 404);
            if (!in_array($row['status'] ?? '', ['created','confirmed'], true)) {
                return back()->withErrors(['cj'=>'Only a created, unpaid CJ order can be confirmed and paid.']);
            }
            if (empty($row['cj_order_id']) || empty($row['cj_shipment_order_id'])) {
                return back()->withErrors(['cj'=>'CJ order identifiers are incomplete. Inspect the CJ account before proceeding.']);
            }
            if (!is_numeric($row['supplier_amount_usd'] ?? null) || (float)$row['supplier_amount_usd'] <= 0) {
                return back()->withErrors(['cj'=>'CJ has not returned a valid supplier amount yet. Refresh the CJ order status and verify the amount before payment.']);
            }

            if (($row['status'] ?? '') === 'created') {
                $cj->confirmOrder((string)$row['cj_order_id']);
                $db->adminUpdate('cj_fulfillment_orders', ['id'=>'eq.'.$cjOrderId], ['status'=>'confirmed','confirmed_at'=>now()->toIso8601String(),'updated_at'=>now()->toIso8601String()]);
            }

            // Atomically claim the confirmed row. A second simultaneous click cannot submit another payment.
            $claimed = $db->adminUpdate('cj_fulfillment_orders', ['id'=>'eq.'.$cjOrderId,'status'=>'eq.confirmed'], ['status'=>'payment_submitting','updated_at'=>now()->toIso8601String()]);
            if (!$claimed) return back()->withErrors(['cj'=>'Another request has already started this supplier payment. Refresh the order status before continuing.']);
            $paymentStarted = true;
            $cj->payBalance((string)$row['cj_shipment_order_id']);
            $paidRows = $db->adminUpdate('cj_fulfillment_orders', ['id'=>'eq.'.$cjOrderId], ['status'=>'paid','paid_at'=>now()->toIso8601String(),'updated_at'=>now()->toIso8601String(),'last_error'=>null]);
            if (!$paidRows) {
                throw new RuntimeException('CJ accepted the supplier payment, but Veyora could not record the paid status.');
            }
            return back()->with('status','CJ supplier payment submitted successfully.');
        } catch (\Throwable $e) {
            report($e);
            if ($paymentStarted) {
                try { $db->adminUpdate('cj_fulfillment_orders', ['id'=>'eq.'.$cjOrderId], ['status'=>'payment_unknown','last_error'=>mb_substr($e->getMessage(),0,1000),'updated_at'=>now()->toIso8601String()]); } catch (\Throwable $ignored) { report($ignored); }
                return back()->withErrors(['cj'=>'CJ payment response was uncertain. Veyora has blocked another payment attempt. Use “Check CJ payment status” before taking any further action.']);
            }
            $message = $e instanceof SupabaseApiException
                && $e->resource === 'cj_fulfillment_orders'
                && $e->supabaseCode === '23514'
                    ? 'The CJ payment status constraint is outdated. Apply the CJ payment reconciliation SQL before retrying. No supplier payment was submitted.'
                    : $e->getMessage();
            return back()->withErrors(['cj'=>$message]);
        }
    }

    public function refreshCJOrderStatus(string $cjOrderId, SupabaseData $db, CJdropshipping $cj): RedirectResponse
    {
        try {
            $rows = $db->adminSelect('cj_fulfillment_orders', ['select'=>'*','id'=>'eq.'.$cjOrderId,'limit'=>1]);
            $row = $rows[0] ?? null;
            abort_unless($row, 404);
            if (empty($row['cj_order_id'])) return back()->withErrors(['cj'=>'No CJ order ID is saved for this fulfilment.']);

            $details = $cj->orderDetails((string)$row['cj_order_id']);
            $cjStatus = strtoupper((string)($details['orderStatus'] ?? ''));
            $paidStatuses = ['PENDING','PROCESSING','UNSHIPPED','SHIPPED','DELIVERED'];
            $nextStatus = in_array($cjStatus, $paidStatuses, true) ? 'paid' : ( $cjStatus === 'UNPAID' ? 'confirmed' : ( $cjStatus === 'CREATED' ? 'created' : null ));

            $update = [
                'status'=>$nextStatus ?? ($row['status'] ?? 'payment_unknown'),
                'supplier_response'=>$details,
                'cj_order_status'=>$cjStatus,
                'tracking_number'=>$details['trackNumber'] ?? null,
                'tracking_provider'=>$details['trackingProvider'] ?? null,
                'tracking_url'=>$details['trackingUrl'] ?? null,
                'last_synced_at'=>now()->toIso8601String(),
                'updated_at'=>now()->toIso8601String(),
            ];
            $supplierAmount = $details['actualPayment'] ?? $details['orderAmount'] ?? null;
            if (is_numeric($supplierAmount) && (float)$supplierAmount > 0) $update['supplier_amount_usd'] = (float)$supplierAmount;
            if ($nextStatus === 'paid' && empty($row['paid_at'])) $update['paid_at'] = now()->toIso8601String();
            $db->adminUpdate('cj_fulfillment_orders', ['id'=>'eq.'.$cjOrderId], $update);
            return back()->with('status','CJ status refreshed: '.($cjStatus ?: 'unknown').'.');
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors(['cj'=>$e->getMessage()]);
        }
    }

    public function updateOrder(Request $request, string $id, SupabaseData $db, NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'status'=>'required|in:processing,shipped,delivered,cancelled',
            'delivery_fee_on_arrival'=>['nullable','numeric','min:0','max:1000000000'],
            'delivery_provider'=>'nullable|string|max:120',
            'delivery_assigned_name'=>'nullable|string|max:120',
            'delivery_assigned_phone'=>'nullable|string|max:30',
        ]);
        try {
            $orders = $db->select('orders', ['select'=>'id,customer_id,order_number,payment_status,status,delivery_fee_on_arrival,delivery_provider,delivery_assigned_name,delivery_assigned_phone','id'=>'eq.'.$id,'limit'=>1], $this->token());
            $order = $orders[0] ?? null;
            abort_unless($order, 404);
            if (in_array($data['status'], ['processing','shipped','delivered'], true) && ($order['payment_status'] ?? '') !== 'paid') {
                return back()->withErrors(['admin'=>'Only payment-confirmed orders can move into fulfilment.']);
            }

            $update = ['status'=>$data['status'],'updated_at'=>now()->toIso8601String()];
            $deliveryChanged = false;
            foreach (['delivery_provider','delivery_assigned_name','delivery_assigned_phone'] as $field) {
                if ($request->exists($field)) {
                    $value = trim((string)($data[$field] ?? ''));
                    $update[$field] = $value !== '' ? $value : null;
                    $deliveryChanged = $deliveryChanged || (($order[$field] ?? null) !== $update[$field]);
                }
            }
            if ($request->exists('delivery_fee_on_arrival') && $data['delivery_fee_on_arrival'] !== null) {
                if (($order['payment_status'] ?? '') !== 'paid') {
                    return back()->withErrors(['admin'=>'Confirm the product payment before recording the agreed delivery fee.']);
                }
                $fee = round((float)$data['delivery_fee_on_arrival'], 2);
                $update['delivery_fee_on_arrival'] = $fee;
                $update['delivery_fee_collection_status'] = $fee > 0 ? 'pending' : 'not_due';
                $deliveryChanged = $deliveryChanged || round((float)($order['delivery_fee_on_arrival'] ?? 0),2) !== $fee;
            }
            if ($deliveryChanged && ($order['payment_status'] ?? '') !== 'paid') {
                return back()->withErrors(['admin'=>'Assign a delivery partner and confirm the delivery fee only after product payment is confirmed.']);
            }

            $db->update('orders', ['id'=>'eq.'.$id], $update, $this->token());
            $statusMessage = 'Order status and delivery details updated.';
            $previousStatus = (string) ($order['status'] ?? '');
            if ($previousStatus !== $data['status']) {
                $messages = [
                    'processing' => ['Order is being prepared', 'Your order is now being prepared.', 'order'],
                    'shipped' => ['Your order has shipped', 'Your order is on its way.', 'shipping'],
                    'delivered' => ['Your order was delivered', 'Your order has been marked as delivered.', 'shipping'],
                    'cancelled' => ['Your order was cancelled', 'Your order has been cancelled. Contact support if you need help.', 'order'],
                ];
                [$title, $message, $type] = $messages[$data['status']];
                $delivery = $notifications->notify(
                    (string) $order['customer_id'],
                    $title,
                    $message.' Order '.$order['order_number'].'.',
                    $type,
                    route('orders.show', $id),
                    'order-status:'.$id.':'.$previousStatus.':'.$data['status']
                );
                if (($delivery['in_app']['status'] ?? null) !== 'created') {
                    $statusMessage .= ' The in-app notification could not be saved; check application logs.';
                }
            }

            if ($deliveryChanged) {
                $provider = trim((string)($update['delivery_provider'] ?? $order['delivery_provider'] ?? ''));
                $driver = trim((string)($update['delivery_assigned_name'] ?? $order['delivery_assigned_name'] ?? ''));
                $phone = trim((string)($update['delivery_assigned_phone'] ?? $order['delivery_assigned_phone'] ?? ''));
                $fee = (float)($update['delivery_fee_on_arrival'] ?? $order['delivery_fee_on_arrival'] ?? 0);
                $message = 'Your delivery details have been updated.';
                if ($provider !== '') $message .= ' Logistics: '.$provider.'.';
                if ($driver !== '') $message .= ' Assigned contact: '.$driver.'.';
                if ($phone !== '') $message .= ' Phone: '.$phone.'.';
                $message .= $fee > 0
                    ? ' Delivery fee payable directly on arrival: NGN '.number_format($fee,2).'.'
                    : ' No delivery fee has been recorded yet; please confirm with the assigned delivery contact.';
                $notifications->notify(
                    (string)$order['customer_id'],
                    'Delivery partner and fee update · '.$order['order_number'],
                    $message,
                    'shipping',
                    route('orders.show',$id),
                    'delivery-assignment:'.$id.':'.hash('sha256',json_encode($update))
                );
            }

            return back()->with('status', $statusMessage);
        } catch (SupabaseApiException $exception) {
            $message = $exception->isMissingColumn('orders')
                ? 'Delivery assignment is unavailable until the required database changes are applied.'
                : 'The order update could not be saved. Please try again or contact support.';
            return back()->withErrors(['admin'=>$message]);
        } catch (RuntimeException $e) { return back()->withErrors(['admin'=>'The order update could not be saved. Please try again or contact support.']); }
    }
}
