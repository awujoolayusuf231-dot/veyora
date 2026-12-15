-- Applied to the Veyora Ecommerce-Platform Supabase project.
alter table public.products
  add column if not exists source_exchange_rate numeric(18,6),
  add column if not exists source_cost_ngn numeric(18,2),
  add column if not exists markup_amount_ngn numeric(18,2) not null default 0;
