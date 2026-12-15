-- Additive production fix for receiver-paid delivery collection tracking.
-- Existing orders are preserved; outstanding receiver-paid delivery fees start as pending.
alter table public.orders
  add column if not exists delivery_fee_collection_status text not null default 'not_due';

update public.orders
set delivery_fee_collection_status = case
  when coalesce(delivery_fee_on_arrival, 0) > 0 then 'pending'
  else 'not_due'
end
where delivery_fee_collection_status is null
   or delivery_fee_collection_status = 'not_due';

do $$
begin
  if not exists (
    select 1
    from pg_constraint
    where conname = 'orders_delivery_fee_collection_status_check'
      and conrelid = 'public.orders'::regclass
  ) then
    alter table public.orders
      add constraint orders_delivery_fee_collection_status_check
      check (delivery_fee_collection_status in ('not_due', 'pending', 'collected', 'failed')) not valid;
  end if;
end $$;

alter table public.orders
  validate constraint orders_delivery_fee_collection_status_check;

notify pgrst, 'reload schema';
