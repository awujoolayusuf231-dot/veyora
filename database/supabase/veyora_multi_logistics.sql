-- Additive fields for Veyora-owned waybills and independent courier references.
-- Existing orders and RLS policies are preserved.
alter table public.orders
  add column if not exists veyora_waybill_number text,
  add column if not exists logistics_provider text,
  add column if not exists logistics_provider_order_code text,
  add column if not exists delivery_fee_collection_status text not null default 'not_due',
  add column if not exists delivery_fee_collected_amount numeric not null default 0,
  add column if not exists delivery_fee_collected_at timestamptz;

alter table public.orders
  add constraint orders_delivery_fee_collection_status_check
  check (delivery_fee_collection_status in ('not_due', 'pending', 'collected', 'failed'))
  not valid;

create unique index if not exists orders_veyora_waybill_number_unique
  on public.orders (veyora_waybill_number)
  where veyora_waybill_number is not null;

alter table public.orders
  validate constraint orders_delivery_fee_collection_status_check;
