<?php

namespace App\Http\Controllers;

use App\Services\CJdropshipping;
use App\Services\CurrencyRates;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\SupabaseData;
use App\Services\SupabaseApiException;
use App\Services\ShippingQuote;
use App\Services\CheckoutOrderMatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

class StoreController extends Controller
{
    public function index(Request $request, SupabaseData $db): View
    {
        $products = Cache::remember('veyora:home:products:v1', now()->addSeconds(30), fn () => $db->select('products', ['select'=>'id,name,slug,description,price,compare_at_price,currency,image_url,stock_quantity,origin_country,shipping_info','status'=>'eq.active','order'=>'created_at.desc','limit'=>12]));
        $categories = Cache::remember('veyora:store:categories:v1', now()->addMinutes(5), fn () => $db->select('categories', ['select'=>'id,name,slug','order'=>'name.asc']));
        return view('home', compact('products','categories'));
    }

    public function products(Request $request, SupabaseData $db): View
    {
        $query = ['select'=>'id,name,slug,description,price,compare_at_price,currency,image_url,stock_quantity,origin_country,shipping_info','status'=>'eq.active','order'=>'created_at.desc','limit'=>48];
        if ($request->filled('q')) $query['name'] = 'ilike.*'.str_replace(['%','_'], '', $request->string('q')->toString()).'*';
        if ($request->filled('category')) $query['category_id'] = 'eq.'.(int) $request->input('category');
        if ($request->input('collection') === 'made-in-nigeria' || $request->input('origin') === 'Nigeria') { $query['source_provider'] = 'eq.manual'; $query['origin_country'] = 'ilike.*Nigeria*'; }
        if ($request->input('collection') === 'global-finds') $query['source_provider'] = 'in.(cj,aliexpress)';
        if ($request->input('origin') === 'international') $query['origin_country'] = 'not.ilike.*Nigeria*';
        $cacheKey = 'veyora:catalog:'.hash('sha256', json_encode($query));
        $products = Cache::remember($cacheKey, now()->addSeconds(20), fn () => $db->select('products', $query));
        $categories = Cache::remember('veyora:store:categories:v1', now()->addMinutes(5), fn () => $db->select('categories', ['select'=>'id,name,slug','order'=>'name.asc']));
        return view('products.index', compact('products','categories'));
    }

    public function show(string $slug, SupabaseData $db): View
    {
        $rows = Cache::remember('veyora:product:'.hash('sha256', $slug), now()->addSeconds(20), fn () => $db->select('products', ['select'=>'*','slug'=>'eq.'.$slug,'status'=>'eq.active','limit'=>1]));
        abort_unless($rows, 404);
        $product = $rows[0];
        if (is_string($product['source_variant_data'] ?? null)) {
            $product['source_variant_data'] = json_decode($product['source_variant_data'], true) ?: [];
        }
        $gallery = $product['gallery_images'] ?? [];
        if (is_string($gallery)) $gallery = json_decode($gallery, true) ?: [];
        $product['gallery_images'] = array_values(array_unique(array_filter(array_merge([$product['image_url'] ?? null], $gallery))));
        $sellerReviews = [];
        $sellerRatingAverage = 0;
        $reviewsUnavailable = false;
        $sellerProfile = null;
        $supplierId = (string)($product['supplier_id'] ?? '');
        if ($supplierId !== '') {
            try {
                $sellerReviews = $db->adminSelect('order_reviews', [
                    'select'=>'id,reviewer_name,rating,review,created_at',
                    'reviewee_id'=>'eq.'.$supplierId,
                    'reviewer_role'=>'eq.buyer',
                    'reviewee_role'=>'eq.seller',
                    'order'=>'created_at.desc',
                    'limit'=>12,
                ]);
            } catch (SupabaseApiException $exception) {
                if (! $exception->isMissingTable('order_reviews') && ! $exception->isMissingColumn('order_reviews')) {
                    throw $exception;
                }
                $reviewsUnavailable = true;
            }
            if ($sellerReviews) $sellerRatingAverage = round(array_sum(array_map(fn($r)=>(int)$r['rating'],$sellerReviews)) / count($sellerReviews), 1);
            $profiles = $db->adminSelect('supplier_profiles', ['select'=>'id,business_name','id'=>'eq.'.$supplierId,'limit'=>1]);
            $sellerProfile = $profiles[0] ?? null;
        }
        return view('products.show', compact('product','sellerReviews','sellerRatingAverage','sellerProfile','reviewsUnavailable'));
    }

    public function addToCart(Request $request, string $id, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'quantity'=>['required','integer','min:1','max:20'],
            'variant_id'=>['nullable','string','max:200'],
            'manual_options'=>['nullable','array'],
            'manual_options.*'=>['string','max:120'],
        ]);
        $rows = $db->select('products', [
            'select'=>'id,supplier_id,name,slug,price,currency,image_url,stock_quantity,origin_country,shipping_info,shipping_fee_ngn,source_provider,source_product_id,source_origin_country_code,source_variant_data,manual_variants,gallery_images',
            'id'=>'eq.'.$id,'status'=>'eq.active','limit'=>1,
        ]);
        abort_unless($rows, 404);
        $product = $rows[0];
        if (strtoupper((string) ($product['currency'] ?? 'NGN')) !== 'NGN') {
            return back()->withErrors(['cart' => 'This product is not yet priced for Naira checkout.']);
        }

        $variants = $product['source_variant_data'] ?? [];
        if (is_string($variants)) $variants = json_decode($variants, true) ?: [];
        $selectedVariant = null;
        $variantId = null;
        if (($product['source_provider'] ?? '') === 'cj') {
            if (!$variants) return back()->withErrors(['cart'=>'This CJ product has no synced variant information yet. Please try again later.']);
            $variantId = (string) ($data['variant_id'] ?? '');
            foreach ($variants as $variant) {
                if ((string) ($variant['id'] ?? '') === $variantId) { $selectedVariant = $variant; break; }
            }
            if (!$selectedVariant) return back()->withErrors(['cart'=>'Choose a valid product option before adding it to your cart.']);
            if ((int) ($selectedVariant['stock'] ?? 0) < (int) $data['quantity']) {
                return back()->withErrors(['cart'=>'The selected option does not have enough stock. Please choose another option or reduce the quantity.']);
            }
        } else {
            if ((int) ($product['stock_quantity'] ?? 0) < (int) $data['quantity']) return back()->withErrors(['cart'=>'There is not enough stock available.']);
            $manualGroups = $product['manual_variants'] ?? [];
            if (is_string($manualGroups)) $manualGroups = json_decode($manualGroups, true) ?: [];
            $chosen = $request->input('manual_options', []);
            foreach ($manualGroups as $group) {
                $groupName = (string) ($group['name'] ?? '');
                $choice = (string) ($chosen[$groupName] ?? '');
                if ($choice === '' || !in_array($choice, $group['options'] ?? [], true)) return back()->withErrors(['cart'=>'Choose a valid '.($groupName ?: 'product').' option.']);
                $selectedVariant = $selectedVariant ?? [];
                $selectedVariant[$groupName] = $choice;
            }
        }

        if (is_array($selectedVariant) && !isset($selectedVariant['id'])) $variantId = 'manual-'.substr(hash('sha256', json_encode($selectedVariant)), 0, 12);
        $cart = session('cart', []);
        $cartKey = $id.($variantId ? ':'.$variantId : '');
        $existingQuantity = (int) ($cart[$cartKey]['quantity'] ?? 0);
        $newQuantity = min(20, $existingQuantity + (int) $data['quantity']);
        $available = $selectedVariant && isset($selectedVariant['stock']) ? (int) $selectedVariant['stock'] : (int) $product['stock_quantity'];
        if ($newQuantity > $available) return back()->withErrors(['cart'=>'Your cart quantity would exceed available stock.']);

        $retailPrice = $selectedVariant && isset($selectedVariant['price_ngn'])
            ? (float)$selectedVariant['price_ngn'] : (float)$product['price'];
        $cart[$cartKey] = [
            'id'=>$id, 'product_id'=>$id, 'supplier_id'=>$product['supplier_id'] ?? null,
            'name'=>$product['name'], 'slug'=>$product['slug'], 'price'=>$retailPrice,
            'currency'=>$product['currency'], 'image_url'=>$product['image_url'], 'quantity'=>$newQuantity,
            'source_provider'=>$product['source_provider'] ?? 'manual',
            'source_product_id'=>$product['source_product_id'] ?? null,
            'source_origin_country_code'=>$product['source_origin_country_code'] ?? null,
            'supplier_variant_id'=>$selectedVariant['id'] ?? null,
            'supplier_sku'=>$selectedVariant['sku'] ?? null,
            'selected_variant_name'=>is_array($selectedVariant) && !isset($selectedVariant['id']) ? implode(' / ', array_map(fn($k,$v)=>$k.': '.$v,array_keys($selectedVariant),array_values($selectedVariant))) : ($selectedVariant['name'] ?? null),
            'variant_stock'=>$selectedVariant['stock'] ?? null,
            'available_stock'=>$selectedVariant['stock'] ?? (int)$product['stock_quantity'],
            'shipping_fee_ngn'=>(float)($product['shipping_fee_ngn'] ?? 0),
        ];
        session(['cart'=>$cart]);
        session()->forget(['checkout.shipping_quote','checkout.shipping_details','checkout.checkout_token']);
        return redirect()->route('cart.index')->with('status','Added to your cart.');
    }

    public function cart(): View { return view('cart.index', ['cart'=>session('cart', [])]); }

    public function updateCart(Request $request): RedirectResponse
    {
        $data = $request->validate(['items'=>['required','array'],'items.*'=>['integer','min:0','max:20'],'remove_item'=>['nullable','string','max:300']]);
        $cart = session('cart', []);
        if (!empty($data['remove_item']) && isset($cart[$data['remove_item']])) {
            unset($cart[$data['remove_item']]);
        }
        foreach ($data['items'] as $id=>$quantity) {
            if (!isset($cart[$id])) continue;
            if ($quantity > (int)($cart[$id]['available_stock'] ?? 20)) {
                return back()->withErrors(['cart'=>'The requested quantity exceeds the latest stock available for '.($cart[$id]['name'] ?? 'this item').'.']);
            }
            if ($quantity === 0) unset($cart[$id]); else $cart[$id]['quantity']=$quantity;
        }
        session(['cart'=>$cart]);
        session()->forget(['checkout.shipping_quote','checkout.shipping_details','checkout.checkout_token']);
        return back()->with('status','Cart updated. Recalculate shipping before checkout.');
    }

    public function clearCart(): RedirectResponse
    {
        session()->forget(['cart','checkout.shipping_quote','checkout.shipping_details','checkout.checkout_token']);
        return redirect()->route('cart.index')->with('status','Your cart has been cleared.');
    }

    public function deletePendingOrder(string $id, SupabaseData $db): RedirectResponse
    {
        $userId = (string) session('supabase.user.id', '');
        $orders = $db->adminSelect('orders', [
            'select'=>'id,customer_id,status,payment_status,payment_authorization_url,payment_reference',
            'id'=>'eq.'.$id, 'customer_id'=>'eq.'.$userId, 'limit'=>1,
        ]);
        $order = $orders[0] ?? null;
        abort_unless($order, 404);

        if (($order['status'] ?? '') !== 'pending' || ($order['payment_status'] ?? '') !== 'pending') {
            return back()->withErrors(['order'=>'Only unpaid pending orders can be removed. Paid and active orders are protected.']);
        }

        // An active Paystack authorization URL can still be used to complete payment.
        // Keep the order intact until the payment link is no longer active.
        if (!empty($order['payment_authorization_url'])) {
            return back()->withErrors(['order'=>'This checkout still has an active Paystack payment link. Do not delete it while payment may still be completed.']);
        }

        $deleted = $db->adminDelete('orders', [
            'id'=>'eq.'.$id,
            'customer_id'=>'eq.'.$userId,
            'status'=>'eq.pending',
            'payment_status'=>'eq.pending',
        ]);
        if (!$deleted) return back()->withErrors(['order'=>'This order could not be removed. Refresh and try again.']);

        return redirect()->route('account')->with('status','Unpaid pending order removed.');
    }

    public function checkout(): View|RedirectResponse
    {
        if (empty(session('cart', []))) return redirect()->route('cart.index')->withErrors(['cart'=>'Your cart is empty.']);
        return view('cart.checkout', [
            'cart'=>session('cart', []),
            'shippingQuote'=>session('checkout.shipping_quote'),
            'shippingDetails'=>session('checkout.shipping_details', []),
        ]);
    }

    public function quoteShipping(Request $request, CJdropshipping $cj, CurrencyRates $fx, ShippingQuote $shipping): RedirectResponse
    {
        $details = $request->validate([
            'shipping_name'=>'required|string|max:120',
            'shipping_phone'=>'required|string|max:30',
            'shipping_address'=>'required|string|max:500',
            'shipping_city'=>'required|string|max:100',
            'shipping_state'=>'required|string|max:100',
            'shipping_country'=>'required|string|max:100',
            'shipping_country_code'=>['required','string','size:2','regex:/^[A-Za-z]{2}$/'],
            'shipping_postal_code'=>'nullable|string|max:30',
        ]);
        $cart = session('cart', []);
        if (!$cart) return redirect()->route('cart.index');

        try {
            $cjGroups = [];
            $manualShippingNgn = 0.0;
            $manualShippingFallbackNgn = 0.0;
            $hasManualItems = false;
            foreach ($cart as $item) {
                if (($item['source_provider'] ?? 'manual') === 'cj') {
                    $origin = strtoupper((string) ($item['source_origin_country_code'] ?? ''));
                    $variant = (string) ($item['supplier_variant_id'] ?? '');
                    if ($origin === '' || $variant === '') {
                        throw new RuntimeException('A CJ item is missing its live variant or warehouse origin. Re-sync the product before checkout.');
                    }
                    $cjGroups[$origin][] = ['vid'=>$variant,'quantity'=>(int)$item['quantity']];
                } else {
                    $hasManualItems = true;
                    $manualShippingFallbackNgn = max($manualShippingFallbackNgn, (float) ($item['shipping_fee_ngn'] ?? 0));
                }
            }

            $manualShipping = $hasManualItems ? $shipping->manualOrderFee($details, $manualShippingFallbackNgn) : null;
            $manualShippingNgn = (float) ($manualShipping['fee'] ?? 0);
            $manualDeliveryNeedsConfirmation = (bool) ($manualShipping['delivery_fee_confirmation_required'] ?? false);

            $options = [];
            if (!$cjGroups) {
                $options[] = [
                    'key'=>'veyora-standard',
                    'name'=>$manualShipping['method'] ?? 'Veyora delivery — pay on arrival',
                    'shipping_fee_ngn'=>round($manualShippingNgn, 2),
                    'pay_now_shipping_fee_ngn'=>0,
                    'delivery_fee_on_arrival_ngn'=>round($manualShippingNgn, 2),
                    'delivery_fee_confirmation_required'=>$manualDeliveryNeedsConfirmation,
                    'payment_timing'=>$manualDeliveryNeedsConfirmation
                        ? 'The assigned delivery partner will confirm the actual route fee with the customer before dispatch. No estimated delivery fee is charged at checkout.'
                        : 'Pay the delivery fee of NGN '.number_format($manualShippingNgn, 2).' directly to the delivery partner on arrival.',
                    'estimate'=>$manualShipping['estimate'] ?? 'Delivery fee is paid on arrival',
                    'source'=>'manual',
                ];
            } else {
                $rate = $fx->usdToNgn();
                $common = null;
                foreach ($cjGroups as $origin=>$products) {
                    $rows = $cj->freightCalculate($origin, strtoupper($details['shipping_country_code']), $products, $details['shipping_postal_code'] ?: null);
                    $byName = [];
                    foreach ($rows as $row) {
                        $name = trim((string)($row['logisticName'] ?? ''));
                        if ($name === '') continue;
                        $usd = (float)($row['totalPostageFee'] ?? 0);
                        if ($usd <= 0) {
                            $usd = (float)($row['logisticPrice'] ?? 0)
                                + (float)($row['taxesFee'] ?? 0)
                                + (float)($row['clearanceOperationFee'] ?? 0);
                        }
                        if ($usd <= 0) continue;
                        $byName[$name] = [
                            'usd'=>$usd,
                            'estimate'=>(string)($row['logisticAging'] ?? 'Delivery estimate unavailable'),
                        ];
                    }
                    if ($common === null) {
                        $common = $byName;
                    } else {
                        $common = array_intersect_key($common, $byName);
                        foreach ($common as $name=>$quote) {
                            $common[$name]['usd'] += $byName[$name]['usd'];
                            $common[$name]['estimate'] = $common[$name]['estimate'].' / '.$byName[$name]['estimate'];
                        }
                    }
                }
                foreach (($common ?? []) as $name=>$quote) {
                    $options[] = [
                        'key'=>'cj-'.substr(hash('sha256',$name),0,12),
                        'name'=>$name,
                        'shipping_fee_ngn'=>round(((float)$quote['usd'] * $rate) + $manualShippingNgn, 2),
                        'pay_now_shipping_fee_ngn'=>round((float)$quote['usd'] * $rate, 2),
                        'delivery_fee_on_arrival_ngn'=>round($manualShippingNgn, 2),
                        'delivery_fee_confirmation_required'=>$manualDeliveryNeedsConfirmation,
                        'payment_timing'=>$manualShippingNgn > 0
                            ? 'CJ freight is prepaid with your order; the manual-product delivery fee is paid to the courier on arrival.'
                            : ($manualDeliveryNeedsConfirmation
                                ? 'CJ freight is prepaid with your order. The assigned delivery partner will confirm any manual-product delivery fee before dispatch.'
                                : 'CJ freight is prepaid with your order.'),
                        'source_amount_usd'=>round((float)$quote['usd'], 2),
                        'exchange_rate'=>$rate,
                        'estimate'=>$quote['estimate'].($manualDeliveryNeedsConfirmation ? ' Manual-product delivery fee will be confirmed by Veyora logistics before dispatch.' : ''),
                        'source'=>'cj',
                    ];
                }
                if (!$options) throw new RuntimeException('CJ did not return a shipping method that can serve every CJ warehouse in this cart and destination. Try a different destination or order the products separately.');
            }

            usort($options, fn($a,$b) => $a['shipping_fee_ngn'] <=> $b['shipping_fee_ngn']);
            $quote = [
                'options'=>$options,
                'expires_at'=>now()->addMinutes(15)->timestamp,
                'quoted_at'=>now()->toIso8601String(),
                'checkout_token'=>Str::isUuid((string) session('checkout.checkout_token'))
                    ? (string) session('checkout.checkout_token')
                    : (string) Str::uuid(),
            ];
            session(['checkout.shipping_quote'=>$quote,'checkout.shipping_details'=>$details,'checkout.checkout_token'=>$quote['checkout_token']]);
            return redirect()->route('checkout')->with('status','Shipping options calculated. Choose your preferred delivery method below.');
        } catch (RuntimeException $e) {
            session()->forget('checkout.shipping_quote');
            session(['checkout.shipping_details'=>$details]);
            return redirect()->route('checkout')->withErrors(['shipping'=>$e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            session()->forget('checkout.shipping_quote');
            session(['checkout.shipping_details'=>$details]);
            return redirect()->route('checkout')->withErrors(['shipping'=>'We could not calculate shipping right now. Please try again.']);
        }
    }

    public function placeOrder(Request $request, SupabaseData $db): RedirectResponse
    {
        $request->validate(['shipping_method'=>'required|string|max:100']);
        $session = session('supabase');
        $cart = session('cart', []);
        $quote = session('checkout.shipping_quote');
        $data = session('checkout.shipping_details', []);
        if (!$cart) return redirect()->route('cart.index')->withErrors(['cart'=>'Your cart is empty.']);
        if (!$quote || (int)($quote['expires_at'] ?? 0) < now()->timestamp) {
            session()->forget('checkout.shipping_quote');
            return redirect()->route('checkout')->withErrors(['shipping'=>'Your shipping quote has expired. Please calculate shipping again.']);
        }
        $shippingOption = collect($quote['options'] ?? [])->firstWhere('key', $request->input('shipping_method'));
        if (!$shippingOption || !$data) return redirect()->route('checkout')->withErrors(['shipping'=>'Choose a valid shipping option and calculate shipping again.']);

        foreach ($cart as $item) {
            if (strtoupper((string) ($item['currency'] ?? 'NGN')) !== 'NGN') return redirect()->route('cart.index')->withErrors(['cart'=>'Your cart contains an item that is not priced for Naira checkout yet.']);
            if (($item['source_provider'] ?? 'manual') === 'cj' && empty($item['supplier_variant_id'])) return redirect()->route('cart.index')->withErrors(['cart'=>'A CJ product is missing its selected variant. Please remove it and add it again.']);
        }

        $token = (string) ($quote['checkout_token'] ?? session('checkout.checkout_token', ''));
        if (!Str::isUuid($token)) {
            $token = (string) Str::uuid();
            $quote['checkout_token'] = $token;
            session(['checkout.shipping_quote'=>$quote,'checkout.checkout_token'=>$token]);
        }

        try {
            // Serialize checkout attempts per customer, not only per quote token.
            // A recalculated quote or restored cart must still find the same unpaid order.
            $customerLock = 'veyora:checkout:user:'.(string)$session['user']['id'];
            return Cache::lock($customerLock, 45)->block(12, function () use ($db, $session, $cart, $data, $shippingOption, $token) {
                $found = $db->adminSelect('orders', [
                    'select'=>'id,order_number,total,payment_status,payment_reference,payment_authorization_url,customer_id',
                    'checkout_token'=>'eq.'.$token,'limit'=>1,
                ]);
                $order = $found[0] ?? null;
                if ($order && (string)($order['customer_id'] ?? '') !== (string)$session['user']['id']) abort(403);

                // A new shipping quote gets a new token after the customer returns from
                // Paystack or restores the same unpaid cart. Match the existing pending
                // order by exact products/variants/quantities and delivery destination.
                if (!$order) {
                    $pendingOrders = $db->adminSelect('orders', [
                        'select'=>'id,order_number,total,payment_status,payment_reference,payment_authorization_url,customer_id,status,shipping_name,shipping_phone,shipping_address,shipping_city,shipping_state,shipping_country,shipping_country_code,shipping_postal_code',
                        'customer_id'=>'eq.'.$session['user']['id'],
                        'payment_status'=>'eq.pending',
                        'status'=>'eq.pending',
                        'order'=>'created_at.desc',
                        'limit'=>30,
                    ]);
                    $matcher = app(CheckoutOrderMatcher::class);
                    foreach ($pendingOrders as $candidate) {
                        $candidateItems = $db->adminSelect('order_items', [
                            'select'=>'product_id,supplier_variant_id,quantity',
                            'order_id'=>'eq.'.$candidate['id'],
                        ]);
                        if ($matcher->matches($candidate, $candidateItems, $cart, $data)) {
                            $order = $candidate;
                            break;
                        }
                    }
                }

                if ($order && ($order['payment_status'] ?? '') === 'paid') {
                    session()->forget(['cart','checkout.shipping_quote','checkout.shipping_details','checkout.checkout_token']);
                    return redirect()->route('orders.show', $order['id'])->with('status', 'Payment confirmed. Your order is already recorded.');
                }
                if ($order && !empty($order['payment_authorization_url'])) return redirect()->away($order['payment_authorization_url']);

                if (!$order) {
                    $subtotal = array_sum(array_map(fn($item)=>(float)$item['price']*(int)$item['quantity'], $cart));
                    $shippingPaidOnline = (float)($shippingOption['pay_now_shipping_fee_ngn'] ?? $shippingOption['shipping_fee_ngn']);
                    $deliveryFeeOnArrival = (float)($shippingOption['delivery_fee_on_arrival_ngn'] ?? 0);
                    $total = round($subtotal + $shippingPaidOnline, 2);
                    $created = $db->insert('orders', [
                        'customer_id'=>$session['user']['id'],'checkout_token'=>$token,
                        'order_number'=>'ORD-'.strtoupper(Str::random(10)),
                        'status'=>'pending','currency'=>'NGN','subtotal'=>$subtotal,
                        'shipping_fee'=>$shippingPaidOnline,'delivery_fee_on_arrival'=>$deliveryFeeOnArrival,'total'=>$total,
                        'shipping_name'=>$data['shipping_name'],'shipping_phone'=>$data['shipping_phone'],
                        'shipping_address'=>$data['shipping_address'],'shipping_city'=>$data['shipping_city'],
                        'shipping_state'=>$data['shipping_state'],'shipping_country'=>$data['shipping_country'],
                        'shipping_country_code'=>strtoupper($data['shipping_country_code']),
                        'shipping_postal_code'=>$data['shipping_postal_code'] ?? null,
                        'shipping_method'=>$shippingOption['name'],
                        'shipping_estimate'=>trim((string)($shippingOption['estimate'] ?? '')
                            .($deliveryFeeOnArrival > 0 ? ' | Delivery fee due on arrival: NGN '.number_format($deliveryFeeOnArrival,2) : '')
                            .(!empty($shippingOption['payment_timing']) ? ' | '.$shippingOption['payment_timing'] : '')),
                        'shipping_quote_expires_at'=>now()->addMinutes(15)->toIso8601String(),
                        'payment_provider'=>'paystack','payment_reference'=>'VEY-'.strtoupper(Str::random(18)),'payment_status'=>'pending',
                    ], $session['access_token']);
                    $order = $created[0] ?? null;
                    if (!$order) throw new RuntimeException('Your order could not be created. Please retry checkout.');
                }

                $savedItems = $db->select('order_items', ['select'=>'id','order_id'=>'eq.'.$order['id'],'limit'=>1], $session['access_token']);
                if (!$savedItems) {
                    $items = array_map(fn($item)=>[
                        'order_id'=>$order['id'],'product_id'=>$item['product_id'] ?? $item['id'],
                        'product_name'=>$item['name'],'quantity'=>$item['quantity'],
                        'unit_price'=>$item['price'],'line_total'=>$item['price']*$item['quantity'],
                        'supplier_id'=>$item['supplier_id'] ?? null,'supplier_variant_id'=>$item['supplier_variant_id'] ?? null,
                        'supplier_sku'=>$item['supplier_sku'] ?? null,'selected_variant_name'=>$item['selected_variant_name'] ?? null,
                        'source_provider'=>$item['source_provider'] ?? 'manual','source_product_id'=>$item['source_product_id'] ?? null,
                        'source_origin_country_code'=>$item['source_origin_country_code'] ?? null,
                    ], array_values($cart));
                    $db->insert('order_items', $items, $session['access_token']);
                }

                $email = (string)($session['user']['email'] ?? '');
                if ($email === '') throw new RuntimeException('Your account does not have an email address for payment.');
                $payment = app(PaymentGatewayInterface::class)->initialize($email, (int)round(((float)$order['total'])*100), (string)$order['payment_reference'], [
                    'order_id'=>$order['id'],'order_number'=>$order['order_number'],'customer_id'=>$session['user']['id'],
                ]);
                $db->adminUpdate('orders', ['id'=>'eq.'.$order['id']], ['payment_authorization_url'=>$payment['authorization_url']]);
                session()->forget(['cart','checkout.shipping_quote','checkout.shipping_details','checkout.checkout_token']);
                return redirect()->away($payment['authorization_url']);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            return redirect()->route('checkout')->withErrors(['checkout'=>'Your payment is already being prepared. Please wait and check your orders before trying again.']);
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('checkout')->withErrors(['checkout'=>'We could not start your payment. Your checkout has been protected against duplicate orders. Please retry in a moment.']);
        }
    }

    public function restoreAbandonedCart(string $id, SupabaseData $db): RedirectResponse
    {
        $userId = (string) session('supabase.user.id', '');
        $token = (string) session('supabase.access_token', '');
        $orders = $db->select('orders', ['select'=>'id,customer_id,payment_status,status','id'=>'eq.'.$id,'customer_id'=>'eq.'.$userId,'limit'=>1], $token);
        $order = $orders[0] ?? null;
        abort_unless($order, 404);
        if (($order['payment_status'] ?? '') === 'paid' || ($order['status'] ?? '') !== 'pending') {
            return redirect()->route('orders.show',$id)->withErrors(['cart'=>'Only unpaid, pending checkouts can be restored to your cart.']);
        }
        $items = $db->select('order_items', ['select'=>'product_id,product_name,quantity,unit_price,supplier_variant_id,supplier_sku,selected_variant_name,source_provider,source_product_id,source_origin_country_code,supplier_id','order_id'=>'eq.'.$id], $token);
        if (!$items) return redirect()->route('orders.show',$id)->withErrors(['cart'=>'The saved items for this checkout could not be found.']);
        $cart = session('cart', []);
        $restored = 0;
        $skipped = [];
        foreach ($items as $item) {
            $productId = (string)($item['product_id'] ?? '');
            $products = $productId !== '' ? $db->select('products', ['select'=>'id,supplier_id,name,slug,price,currency,image_url,stock_quantity,shipping_fee_ngn,source_provider,source_product_id,source_origin_country_code,source_variant_data','id'=>'eq.'.$productId,'status'=>'eq.active','limit'=>1]) : [];
            $product = $products[0] ?? null;
            if (!$product) { $skipped[] = $item['product_name'] ?? 'Unavailable item'; continue; }
            $variantId = (string)($item['supplier_variant_id'] ?? '');
            $variant = null;
            $available = (int)($product['stock_quantity'] ?? 0);
            if (($product['source_provider'] ?? '') === 'cj' && $variantId !== '') {
                $variants = $product['source_variant_data'] ?? [];
                if (is_string($variants)) $variants = json_decode($variants, true) ?: [];
                foreach ($variants as $candidate) if ((string)($candidate['id'] ?? '') === $variantId) { $variant = $candidate; break; }
                if (!$variant) { $skipped[] = $product['name']; continue; }
                $available = (int)($variant['stock'] ?? 0);
            }
            $quantity = min((int)($item['quantity'] ?? 1), $available, 20);
            if ($quantity < 1) { $skipped[] = $product['name']; continue; }
            $key = $productId.($variantId !== '' ? ':'.$variantId : '');
            $existing = (int)($cart[$key]['quantity'] ?? 0);
            $cart[$key] = [
                'id'=>$productId, 'product_id'=>$productId, 'supplier_id'=>$product['supplier_id'] ?? ($item['supplier_id'] ?? null),
                'name'=>$product['name'], 'slug'=>$product['slug'], 'price'=>(float)($variant['price_ngn'] ?? $product['price']),
                'currency'=>$product['currency'] ?? 'NGN', 'image_url'=>$product['image_url'] ?? null,
                'quantity'=>min(20,$existing+$quantity), 'source_provider'=>$product['source_provider'] ?? 'manual',
                'source_product_id'=>$product['source_product_id'] ?? ($item['source_product_id'] ?? null),
                'source_origin_country_code'=>$product['source_origin_country_code'] ?? ($item['source_origin_country_code'] ?? null),
                'supplier_variant_id'=>$variantId ?: null, 'supplier_sku'=>$item['supplier_sku'] ?? null,
                'selected_variant_name'=>$item['selected_variant_name'] ?? ($variant['name'] ?? null),
                'variant_stock'=>$variant['stock'] ?? null, 'available_stock'=>$available,
                'shipping_fee_ngn'=>(float)($product['shipping_fee_ngn'] ?? 0),
            ];
            $restored++;
        }
        if ($restored === 0) return redirect()->route('orders.show',$id)->withErrors(['cart'=>'None of the saved items are currently available.']);
        session(['cart'=>$cart]);
        session()->forget(['checkout.shipping_quote','checkout.shipping_details','checkout.checkout_token']);
        $message = $restored.' item(s) restored to your cart. Review current prices and stock before checkout.';
        if ($skipped) $message .= ' Some unavailable items were skipped: '.implode(', ',$skipped).'.';
        return redirect()->route('cart.index')->with('status',$message);
    }

    public function order(string $id, SupabaseData $db): View
    {
        $token = session('supabase.access_token');
        $orders = $db->select('orders', ['select'=>'*','id'=>'eq.'.$id,'customer_id'=>'eq.'.(string) session('supabase.user.id'),'limit'=>1], $token);
        abort_unless($orders, 404);
        $items = $db->select('order_items', ['select'=>'*','order_id'=>'eq.'.$id], $token);
        $shipments = $db->select('shipments', ['select'=>'id,carrier,tracking_number,tracking_url,status,shipped_at,delivered_at,estimated_delivery_at,updated_at','order_id'=>'eq.'.$id,'order'=>'created_at.asc'], $token);
        $cjFulfilmentsUnavailable = false;
        try {
            $cjFulfilments = $db->select('cj_fulfillment_orders', ['select'=>'order_id,origin_country_code,logistic_name,cj_order_id,status,tracking_number,tracking_provider,tracking_url,cj_order_status,last_synced_at','order_id'=>'eq.'.$id,'order'=>'origin_country_code.asc'], $token);
        } catch (SupabaseApiException $exception) {
            if (! $exception->isMissingTable('cj_fulfillment_orders') && ! $exception->isMissingColumn('cj_fulfillment_orders')) {
                throw $exception;
            }
            $cjFulfilments = [];
            $cjFulfilmentsUnavailable = true;
        }
        $order = $orders[0];
        $supplierIds = array_values(array_unique(array_filter(array_column($items, 'supplier_id'))));
        $sellerReviewTargets = [];
        $reviewsUnavailable = false;
        try {
            $orderReviews = $db->adminSelect('order_reviews', [
                'select'=>'id,order_id,reviewer_id,reviewee_id,reviewer_role,reviewee_role,reviewer_name,rating,review,created_at',
                'order_id'=>'eq.'.$id,
                'order'=>'created_at.asc',
            ]);
        } catch (SupabaseApiException $exception) {
            if (! $exception->isMissingTable('order_reviews') && ! $exception->isMissingColumn('order_reviews')) {
                throw $exception;
            }
            $orderReviews = [];
            $reviewsUnavailable = true;
        }
        if ($supplierIds) {
            $in = 'in.('.implode(',', $supplierIds).')';
            $supplierProfiles = $db->adminSelect('supplier_profiles', ['select'=>'id,business_name','id'=>$in,'limit'=>100]);
            $supplierNames = [];
            foreach ($supplierProfiles as $profile) $supplierNames[$profile['id']] = $profile['business_name'];
            foreach ($supplierIds as $supplierId) {
                $sellerReviewTargets[] = [
                    'id'=>$supplierId,
                    'name'=>$supplierNames[$supplierId] ?? 'Veyora seller',
                    'reviewed'=>collect($orderReviews)->contains(fn($r)=>$r['reviewer_role']==='buyer' && $r['reviewer_id']===(string)session('supabase.user.id') && $r['reviewee_id']===$supplierId),
                ];
            }
        }
        return view('orders.show', compact('order','items','shipments','cjFulfilments','sellerReviewTargets','orderReviews','reviewsUnavailable','cjFulfilmentsUnavailable'));
    }
}
