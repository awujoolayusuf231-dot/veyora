-- Store CJ tracking snapshots and expose only safe tracking columns to the owning customer.
alter table public.cj_fulfillment_orders
  add column if not exists cj_order_status text,
  add column if not exists tracking_number text,
  add column if not exists tracking_provider text,
  add column if not exists tracking_url text,
  add column if not exists last_synced_at timestamptz;

create policy "Customers can view their CJ tracking"
on public.cj_fulfillment_orders
for select to authenticated
using (
  exists (
    select 1 from public.orders o
    where o.id = cj_fulfillment_orders.order_id
      and o.customer_id = (select auth.uid())
  )
);

grant select (
  order_id, origin_country_code, logistic_name, cj_order_id, status,
  tracking_number, tracking_provider, tracking_url, cj_order_status, last_synced_at
) on public.cj_fulfillment_orders to authenticated;
