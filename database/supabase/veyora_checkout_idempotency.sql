-- Prevent duplicate orders on repeated checkout submits and retain the Paystack URL for safe retries.
alter table public.orders
  add column if not exists checkout_token uuid,
  add column if not exists payment_authorization_url text;

create unique index if not exists orders_checkout_token_unique
  on public.orders (checkout_token)
  where checkout_token is not null;

notify pgrst, 'reload schema';
