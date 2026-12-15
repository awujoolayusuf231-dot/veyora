# Veyora Market — Laravel + Supabase

A Nigeria-and-international multi-supplier ecommerce marketplace foundation. Brand: Veyora Market. Tagline: Shop Local. Discover Global. This project is separate from AderovaPulse and connects only to the dedicated Supabase project `Ecommerce-Platform`.

## Current modules

- Supabase Auth registration, login, logout and server-side Laravel sessions
- Role-protected customer, supplier, support and admin areas
- Public product catalogue, category browsing, search and product details
- Session-based shopping cart
- Customer checkout and Paystack transaction initialization
- Paystack callback and signed webhook verification (server-side amount/currency/reference checks)
- Server-only Supabase secret-key update path for trusted payment status updates
- Supplier onboarding profile for Nigerian and international suppliers
- Supplier product submission with origin country and shipping information (saved as draft)
- Product pages show supplier origin and shipping notes
- Supabase PostgreSQL tables and RLS for profiles, categories, products, orders and order items
- Sample categories and four preview products in the Supabase database

## Requirements on Windows 11

Install these first and restart VS Code after installation:

1. PHP 8.2 or newer (PHP 8.3/8.4 recommended)
2. Composer 2
3. Node.js 20 or newer (includes npm)
4. VS Code

Check in the VS Code terminal:

```powershell
php -v
composer --version
node -v
npm -v
```

## Open and run in VS Code

1. Download and extract `ecommerce-platform.zip` to a normal folder, for example `C:\Projects\ecommerce-platform`.
2. Open VS Code → **File → Open Folder** → select the extracted `ecommerce-platform` folder (the folder containing `artisan` and `composer.json`).
3. Open **Terminal → New Terminal**. Ensure the terminal is inside that folder.
4. Run these commands in order:

```powershell
Copy-Item .env.example .env
composer install
php artisan key:generate
npm install
npm run build
php artisan serve
```

5. Open the URL printed by Laravel, normally `http://127.0.0.1:8000`.

For live frontend development, stop `php artisan serve` with Ctrl+C, then use two VS Code terminals:

**Terminal 1**

```powershell
php artisan serve
```

**Terminal 2**

```powershell
npm run dev
```

Keep both terminals running while previewing. Open `http://127.0.0.1:8000` in your browser. `npm run build` is for a compiled preview without the Vite dev server.

## Supabase configuration

The `.env.example` already contains the dedicated project URL and publishable key:

- Project URL: `https://sivtryfhbcnwsesxtkzb.supabase.co`
- Publishable key: supplied in `SUPABASE_PUBLISHABLE_KEY`

The publishable key is safe for client-side identification. For Paystack verified callbacks/webhooks to update order payment status securely, add your Supabase server-side secret key to `SUPABASE_SECRET_KEY` in your local `.env`. Keep this key on the Laravel server only: never put it in Vite/JavaScript, Git, screenshots, or chat. Normal customer data access uses the signed-in user's access token so Supabase RLS applies.

The database migrations have already been applied to the dedicated Supabase project. Five categories and four clearly-labelled sample listings were seeded for preview. Replace sample listings with real supplier inventory before accepting live orders.

## First local test

1. Open `/register` and create a customer account.
2. Confirm the email if Supabase email confirmation is enabled.
3. Sign in at `/login`.
4. Browse `/products`, add a product to the cart, then proceed to checkout.
5. Checkout redirects to Paystack when `PAYSTACK_SECRET_KEY` is configured. The callback verifies the transaction directly with Paystack and checks the exact amount, NGN currency, and reference before marking an order paid. A signed Paystack webhook endpoint is also available.

If you want to test signup without email confirmation, you may temporarily disable email confirmations in Supabase Auth settings for a development-only project. Re-enable verification before production.

## Supplier and admin test accounts

New registrations are always assigned the `customer` role. Users must never be able to choose their own privileged role during signup. After registering and verifying the account, an administrator can promote the account in the Supabase SQL Editor:

```sql
-- Replace with the actual auth.users UUID for the verified account.
update public.profiles
set role = 'supplier', updated_at = now()
where id = 'AUTH_USER_UUID_HERE';

-- For the trusted platform administrator only:
update public.profiles
set role = 'admin', updated_at = now()
where id = 'AUTH_USER_UUID_HERE';
```

Do not grant admin to a normal customer or supplier account. After a role change, sign out and sign in again so the session refreshes its profile.

## Important before launch

This is an active development build, not production-ready yet. Before accepting live customer payments, complete provider credential checks and end-to-end tests for CJ freight, Paystack webhooks, order creation, fulfilment and tracking. Refund execution, supplier settlements, AliExpress integration, abandoned-order expiry, stock reservation, image upload, support workflows, production backups and operational monitoring still need completion.

Do not use the sample listings as real stock. Do not launch paid traffic until payment and order integrity tests are complete.


## Veyora Market branding and contact

- Brand: Veyora Market
- Tagline: Shop Local. Discover Global.
- Customer WhatsApp: +234 813 297 1076
- Logo: `public/images/veyora-market-logo.png`
- Brand values can be changed in `.env` using `MARKETPLACE_NAME`, `MARKETPLACE_TAGLINE`, and `MARKETPLACE_WHATSAPP`.

## Paystack configuration

Add these values to your local `.env` (do not send secret values in chat):

```dotenv
PAYSTACK_SECRET_KEY=sk_test_your_test_secret_key
PAYSTACK_CALLBACK_URL="${APP_URL}/payments/paystack/callback"
SUPABASE_SECRET_KEY=your_supabase_server_secret_key
MARKETPLACE_WHATSAPP=2348132971076
```

Use a Paystack **test** secret key while developing. Obtain the Supabase server-side secret key from your dedicated Ecommerce-Platform project's API Keys settings. The Supabase secret key is required for trusted server-side payment-status updates and must never be exposed to browser code. After editing `.env`, run `php artisan config:clear`.

Configure the Paystack webhook URL in the Paystack dashboard as `https://YOUR_PUBLIC_DOMAIN/payments/paystack/webhook`. The webhook is signed and verified. The callback independently verifies the transaction with Paystack before updating the order. Do not switch to live keys until you have tested successful, failed, cancelled, duplicate, and mismatched-amount transactions.

## Version 5 — responsive storefront refresh

This update keeps the existing Laravel + Supabase + Paystack project structure and adds a deliberately different mobile and desktop navigation system.

### Responsive UI changes
- Desktop: wide marketplace header, integrated search, full navigation, secondary discovery links, wider content canvas and multi-column product grids.
- Mobile: compact sticky header, dedicated search row, circular cart/account actions, fixed bottom navigation with safe-area padding, reduced page gutters and touch-friendly controls.
- Product catalogue: horizontally scrollable category chips, denser responsive product grid and mobile-specific card typography.
- Supplier products: compact product cards on phones and a data table on tablet/desktop.
- Customer and supplier dashboards: responsive action cards and simplified mobile content hierarchy.
- Checkout and product detail forms: full-width mobile actions and responsive spacing.

### Local preview
Run the existing Laravel/Vite setup:

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
npm run dev
```

In a second terminal:

```bash
php artisan serve
```

Open `http://127.0.0.1:8000` and use browser developer tools to test mobile and desktop breakpoints. Do not replace your `.env` with `.env.example`; preserve your local credentials.

### Verification performed for this package
- PHP syntax lint passed for PHP files under `app`, `bootstrap`, `config`, `database`, `routes`, and `public`.
- `composer.json` and `package.json` parsed successfully.
- A full Laravel runtime test and Vite production build were not run in this packaging environment because Composer dependencies and `node_modules` are not installed here.

## Version 6 — marketplace operations and fulfilment

### Admin workspace
- Live overview counts for products, pending listings, supplier profiles, pending verification, orders, paid orders and confirmed gross sales.
- Product moderation: admins can activate, return to draft or archive supplier listings.
- Supplier verification: admins can verify, reject or return supplier profiles to pending.
- Order operations: admins can update fulfilment status and assign a shipment to each supplier represented in a paid order.
- Shipment creation is restricted by database row-level security to admins.

### Supplier workspace
- Supplier order list is limited by the signed-in supplier's own order items.
- Suppliers can see the delivery details for orders containing their products.
- Where an admin has assigned a shipment, the supplier can update carrier, tracking number, tracking URL, estimated delivery and shipment status.

### Customer workspace
- Account dashboard now displays order history, payment status, fulfilment status and order totals.

### Database security
- Prevented users from changing their own profile role.
- Moved the role-check helper out of the exposed API schema while retaining its use in row-level security policies.
- Corrected product-review eligibility so the reviewed product must actually be included in the customer's delivered order.
- Added an admin-only shipment management policy.

### Checkout data integrity update
- Cart line items now retain the supplier ID from the selected product and send it with the order item, enabling supplier-scoped order visibility and shipment assignment.

### Known items still requiring implementation/testing
- CJdropshipping catalogue search and draft import are now implemented in V7, but require a real CJ API key and an authenticated live test. AliExpress remains in developer onboarding/setup until its current Drop Shipping application and API permissions are approved. Supplier order placement, automated stock refresh and logistics tracking still require separate integration work.
- Checkout and Paystack are NGN-only at present. International catalogue origin labels do not mean multi-currency checkout or international delivery rates are ready.
- Atomic inventory reservation/release, abandoned unpaid-order expiry, refunds, supplier settlement/payout execution, shipping fee calculation, image upload, customer support tickets, and production-grade reporting remain to be completed and tested.
- The Supabase Auth setting for leaked-password protection is still disabled. Enable it in Supabase Dashboard → Authentication → Security before production.
- No full Laravel runtime or Vite production build was run in this environment because Composer dependencies and `node_modules` are not installed here.
- Supplier access to customer order addresses is now limited by RLS to payment-confirmed orders containing that supplier's own products. Admin fulfilment updates also prevent unpaid orders from being marked as processing, shipped or delivered.


## V7 — Brand refresh and supplier sourcing
- Replaced the previous storefront layout with a more editorial Veyora design using forest green, warm ivory and gold accents.
- Desktop and mobile now use separate header/navigation and homepage hero compositions rather than a scaled copy of one layout.
- Reworked category discovery, product cards, product listing, sign-in and registration pages. Homepage copy follows PAS and AIDA principles without making unsupported delivery or supplier-verification promises.
- Added `/admin/login` for administrator sign-in; all admin routes still require the database `admin` role.
- Added `/admin/integrations` with setup instructions and server-side environment configuration for AliExpress and CJdropshipping. CJ catalogue search and draft import use the documented API V2 endpoints; credentials must be configured and live-tested. AliExpress is not yet connected because the approved application type and API permissions must be confirmed first.
- Added environment variable placeholders for supplier credentials to `.env.example` only. Existing `.env` files are not edited.

### Admin account setup
Create a normal account first, then assign the role to that exact account in the Supabase SQL Editor (replace the email):
```sql
update public.profiles p
set role = 'admin', updated_at = now()
from auth.users u
where p.id = u.id
  and lower(u.email) = lower('YOUR_REGISTERED_EMAIL');
```
Then sign out of Veyora and open `http://127.0.0.1:8000/admin/login` for local development (or `https://your-domain/admin/login` after deployment). Sign in with the same email and password. Do not make admin role assignment available through public registration.

### Supplier credentials
Add `ALIEXPRESS_APP_KEY`, `ALIEXPRESS_APP_SECRET` and `CJ_API_KEY` to the private server `.env` after the providers approve your developer/API access. Never send secrets in chat or expose them in frontend variables. Clear Laravel's config cache after updating `.env`. CJ product search/import, freight quotes and scheduled stock refresh require an authenticated end-to-end test with your key. CJ unpaid draft-order creation and administrator-approved supplier payment are now implemented; a live CJ account test is still required. Automatic tracking sync remains separate integration work. AliExpress product and order actions are not implemented until the approved Drop Shipping API permissions and supported endpoints are confirmed.

- CJ source cost is stored separately in the product record as `source_price` / `source_currency`; imported items start as drafts with no retail price. Admin must set a retail price in NGN and confirm positive stock before publishing. Supplier variant identifiers, option labels, per-variant USD prices and stock values are captured in `source_variant_data`. V14 adds customer-facing CJ variant selection, variant-specific NGN retail pricing, and variant identifiers on order lines. Publishing still requires admin review and positive stock.

## V8 — CJ inventory and NGN markup
- CJ import now calls the dedicated `product/stock/getInventoryByPid` endpoint and stores the per-variant stock breakdown when CJ returns it.
- USD supplier cost is converted to NGN using the Open Exchange Rates public endpoint (`open.er-api.com`), cached for six hours.
- Product moderation lets admins enter an additional NGN markup; Veyora calculates retail price as converted supplier cost + markup. Manual products retain direct retail-price editing.
- Added Supabase product fields: `source_exchange_rate`, `source_cost_ngn`, and `markup_amount_ngn`. The SQL is in `database/supabase/veyora_cj_currency_markup_fields.sql`.
- Imported products remain drafts for admin review. V14 supports selecting an available variant on the product page and records that variant on the order line.

Before deploying, run `php artisan optimize:clear` and verify CJ API access plus the exchange-rate endpoint from the hosting server. CJ stock is a supplier snapshot at import time, not a continuously synchronized stock feed; automatic scheduled refresh and supplier order fulfilment are separate future work.

## V13 fulfilment and customer tracking update

- Customer order details now display each assigned shipment, carrier, tracking number, carrier tracking link, dispatch timestamp and estimated/delivered dates.
- Supplier shipment updates now reconcile the parent order status from all supplier shipments: processing, shipped, or delivered only when every assigned shipment is delivered.
- Customers receive an in-app `order_update` notification when a supplier shipment status changes.
- Customers are notified when an admin assigns a shipment.
- Admin shipment assignment now verifies that the order is payment-confirmed and that the selected supplier actually owns an item in that order.
- Supplier shipment edits are scoped to the authenticated supplier's own shipment.

### Still required before live fulfilment

- V14 adds destination country/postal-code fields and CJ freight quotes using the selected CJ variant IDs. Shipping options are converted to NGN and added to the Paystack total; quotes expire after 15 minutes. Manual product shipping fees are configurable by admin. These paths still require live CJ API testing before advertising guaranteed international delivery.
- V15 adds a CJ fulfilment queue for paid orders. Veyora creates supplier orders with `payType=3` (no payment), stores the returned CJ identifiers and supplier amount, and exposes a separate administrator-only Confirm & pay action. The payment action is explicit and has an uncertainty lock plus a CJ status refresh to prevent blind repeat charges. No real CJ account call has been tested in this build; verify the CJ response and balance behaviour in a controlled account before production.
- AliExpress order/fulfilment integration is not implemented.
- Test Paystack test-mode webhooks, failed payments, duplicate callbacks, inventory exceptions (including exact CJ variant stock deduction), shipment transitions and customer notifications with controlled test orders.
- Add unpaid-order expiry and stock reservation/release so abandoned checkouts cannot leave inventory inconsistent.
- Supplier settlement/payout, refunds, delivery-fee rules and production operations remain outstanding.


## V14 — CJ variant selection and destination-based shipping

- CJ product pages now require customers to select an available supplier variant before adding the item to the cart. Cart lines retain the product and exact CJ variant ID/SKU, and different variants of the same product can be added separately.
- Imported and periodically synced CJ variants now retain variant-specific USD cost, converted NGN cost, fixed NGN markup and variant-specific retail price. The selected option's price is what checkout charges.
- Checkout collects country, ISO-3166-1 alpha-2 country code and postal/ZIP code. CJ shipping options are requested from the documented freight calculation endpoint using each selected variant and the stock-origin country. Compatible methods across multiple CJ origins are combined; if no common method is returned, checkout asks the customer to split the order rather than inventing a rate.
- Shipping quote options are cached in the Laravel session for 15 minutes, the selected method and fee are stored on the order, and the fee is included in the Paystack amount. Manual product shipping fees are editable in admin and applied per item.
- Supabase migration `veyora_variant_selection_and_shipping_quotes` adds shipping and order-line variant fields. `veyora_variant_aware_paid_inventory` updates the service-role-only payment RPC to check and deduct both aggregate product stock and the exact selected CJ variant stock.
- SQL migrations have been applied to the Veyora Ecommerce-Platform project. Live freight rates and stock deduction still need controlled end-to-end tests using the actual CJ credentials and test orders.


## V15 — CJ order preparation and administrator-approved payment

- New paid-order CJ fulfilment workflow groups CJ order lines by their saved supplier warehouse origin and submits each group through CJ `createOrderV2` using `payType=3`, which creates an unpaid order only.
- The request uses the saved CJ variant ID and quantity, customer delivery details, the checkout-selected logistics method and the saved origin country code. Each attempt is persisted before the external API call to reduce duplicate-order risk.
- Admin Order Operations now displays CJ order IDs and the supplier amount returned by CJ. Supplier payment is a separate Confirm & pay action, never automatic after Paystack payment.
- Payment attempts are marked before calling CJ. If the response is ambiguous, the workflow blocks another payment and provides Check CJ payment status using CJ order details. This is designed to avoid accidental duplicate supplier charges.
- Supabase migrations: `veyora_cj_order_approval_workflow.sql` and `veyora_cj_payment_reconciliation.sql`. Both have been applied to the Veyora Ecommerce-Platform project.
- New checkout order lines snapshot `source_origin_country_code`. Older orders created before this change may not have the origin snapshot and require manual review before CJ submission.
- Live CJ order creation, confirmation and balance-payment tests are not yet completed. Do not treat this as production-verified until tested with a controlled CJ account/order. V16 adds customer tracking visibility and scheduled CJ tracking refresh; live CJ tracking tests, automatic parent-order status reconciliation and AliExpress fulfilment remain outstanding.


## V16 — CJ tracking visibility and scheduled status refresh

- CJ order detail refresh now stores the CJ order status, tracking number, carrier and tracking URL when CJ returns them.
- Customers can view their CJ fulfilment status and tracking details on their order page. RLS grants customers read access only to safe tracking columns for their own orders; private request snapshots and supplier API responses remain service-role-only.
- Admin Order Operations includes a manual Refresh CJ tracking action. A new `veyora:cj-tracking-sync` scheduled command refreshes up to 200 paid, non-terminal CJ orders every 30 minutes when Laravel Scheduler is running.
- Supabase migration `veyora_cj_tracking_visibility.sql` adds tracking fields and the customer-scoped read policy. Live tracking data still depends on CJ returning tracking information for the order.
