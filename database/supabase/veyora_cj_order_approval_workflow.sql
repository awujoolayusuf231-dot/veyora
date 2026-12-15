-- Veyora CJ supplier fulfilment queue.
-- CJ orders are first created with payType=3 (no supplier payment).
-- Supplier balance payment is a separate, explicit admin action.

alter table public.order_items
  add column if not exists source_origin_country_code text;

create table if not exists public.cj_fulfillment_orders (
  id uuid primary key default gen_random_uuid(),
  order_id uuid not null references public.orders(id) on delete cascade,
  origin_country_code text not null check (origin_country_code ~ '^[A-Z]{2}$'),
  logistic_name text not null,
  external_order_number text not null unique,
  cj_order_id text,
  cj_shipment_order_id text,
  status text not null default 'pending_review'
    check (status in ('pending_review','creating','created','confirmed','paid','failed')),
  supplier_amount_usd numeric(14,2),
  request_snapshot jsonb not null default '{}'::jsonb,
  supplier_response jsonb not null default '{}'::jsonb,
  last_error text,
  created_by uuid references auth.users(id) on delete set null,
  confirmed_at timestamptz,
  paid_at timestamptz,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now(),
  unique (order_id, origin_country_code)
);

create index if not exists cj_fulfillment_orders_order_id_idx
  on public.cj_fulfillment_orders(order_id);
create index if not exists cj_fulfillment_orders_status_idx
  on public.cj_fulfillment_orders(status, created_at desc);

alter table public.cj_fulfillment_orders enable row level security;
revoke all on public.cj_fulfillment_orders from anon, authenticated;
grant all on public.cj_fulfillment_orders to service_role;
