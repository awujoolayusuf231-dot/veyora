-- Block duplicate supplier payments when CJ's response is ambiguous.
alter table public.cj_fulfillment_orders
  drop constraint if exists cj_fulfillment_orders_status_check;
alter table public.cj_fulfillment_orders
  add constraint cj_fulfillment_orders_status_check
  check (status in ('pending_review','creating','created','confirmed','payment_submitting','payment_unknown','paid','failed'));
