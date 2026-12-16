-- Veyora Phase 6: per-user notification delivery preferences.
create table if not exists public.user_notification_preferences (
    user_id uuid primary key references public.profiles(id) on delete cascade,
    email_enabled boolean not null default false,
    push_enabled boolean not null default false,
    marketing_email_enabled boolean not null default false,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now()
);
alter table public.user_notification_preferences enable row level security;
grant select, insert, update on public.user_notification_preferences to authenticated;
drop policy if exists "Users view own notification preferences" on public.user_notification_preferences;
create policy "Users view own notification preferences" on public.user_notification_preferences for select to authenticated using ((select auth.uid()) = user_id);
drop policy if exists "Users create own notification preferences" on public.user_notification_preferences;
create policy "Users create own notification preferences" on public.user_notification_preferences for insert to authenticated with check ((select auth.uid()) = user_id);
drop policy if exists "Users update own notification preferences" on public.user_notification_preferences;
create policy "Users update own notification preferences" on public.user_notification_preferences for update to authenticated using ((select auth.uid()) = user_id) with check ((select auth.uid()) = user_id);
