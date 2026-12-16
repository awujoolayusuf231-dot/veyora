-- Phase 5 hardening: one open seller subscription per supplier.
-- Prevents concurrent checkouts and duplicate recurring billing authorizations.
-- Existing production rows were checked before applying this index.
create unique index if not exists seller_subscriptions_one_open_per_supplier_idx
    on public.seller_subscriptions (supplier_id)
    where status in ('pending','active','past_due');

comment on index public.seller_subscriptions_one_open_per_supplier_idx is
    'Allows at most one pending, active or past-due seller subscription per supplier.';
