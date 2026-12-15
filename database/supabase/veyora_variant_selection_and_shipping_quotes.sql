-- Applied to the Veyora Ecommerce-Platform Supabase project.
-- Adds CJ variant snapshots to order lines and persists the delivery quote selected at checkout.
alter table public.products
  add column if not exists source_origin_country_code text,
  add column if not exists shipping_fee_ngn numeric(12,2) not null default 0;

alter table public.orders
  add column if not exists shipping_country text,
  add column if not exists shipping_country_code text,
  add column if not exists shipping_postal_code text,
  add column if not exists shipping_method text,
  add column if not exists shipping_estimate text,
  add column if not exists shipping_quote_expires_at timestamptz;

alter table public.order_items
  add column if not exists supplier_variant_id text,
  add column if not exists supplier_sku text,
  add column if not exists selected_variant_name text,
  add column if not exists source_provider text,
  add column if not exists source_product_id text;

create index if not exists order_items_source_provider_idx
  on public.order_items (source_provider)
  where source_provider is not null;

create index if not exists orders_shipping_quote_expires_idx
  on public.orders (shipping_quote_expires_at)
  where shipping_quote_expires_at is not null;
