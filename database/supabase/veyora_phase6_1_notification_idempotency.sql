-- Make event-driven notifications safe to retry from Paystack webhooks and admin actions.
alter table public.user_notifications add column if not exists event_key text;
create unique index if not exists user_notifications_user_event_key_uidx
    on public.user_notifications(user_id, event_key)
    where event_key is not null;
comment on column public.user_notifications.event_key is
    'Optional idempotency key used to avoid duplicate in-app, email and push notifications.';
