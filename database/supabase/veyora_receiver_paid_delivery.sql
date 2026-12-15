-- Additive change: preserve existing orders and default their receiver-paid delivery fee to zero.
alter table public.orders
  add column if not exists delivery_fee_on_arrival numeric not null default 0
  check (delivery_fee_on_arrival >= 0);
