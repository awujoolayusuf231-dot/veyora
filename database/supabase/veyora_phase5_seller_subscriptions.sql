-- Phase 5: seller subscription plans, billing history and recurring billing state.
-- Additive schema. Existing customer checkout/orders/payments are untouched.

create table if not exists public.seller_subscription_plans (
    id uuid primary key default gen_random_uuid(),
    code text not null unique,
    name text not null,
    description text,
    amount_ngn numeric(12,2) not null check (amount_ngn > 0),
    billing_interval text not null default 'monthly' check (billing_interval = 'monthly'),
    product_limit integer not null default 10 check (product_limit > 0),
    featured_products integer not null default 0 check (featured_products >= 0),
    analytics_enabled boolean not null default false,
    priority_support boolean not null default false,
    active boolean not null default true,
    sort_order integer not null default 0,
    paystack_plan_code text,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now()
);

create table if not exists public.seller_subscriptions (
    id uuid primary key default gen_random_uuid(),
    supplier_id uuid not null references public.profiles(id) on delete cascade,
    plan_id uuid not null references public.seller_subscription_plans(id),
    status text not null default 'pending' check (status in ('pending','active','past_due','cancelled','expired')),
    amount_ngn numeric(12,2) not null check (amount_ngn > 0),
    currency text not null default 'NGN' check (currency = 'NGN'),
    current_period_start timestamptz,
    current_period_end timestamptz,
    grace_until timestamptz,
    cancel_at_period_end boolean not null default false,
    auto_renew boolean not null default false,
    paystack_customer_code text,
    paystack_subscription_code text unique,
    paystack_email_token text,
    last_payment_at timestamptz,
    next_payment_at timestamptz,
    last_payment_reference text,
    last_payment_status text,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now()
);
create index if not exists seller_subscriptions_supplier_status_idx
    on public.seller_subscriptions(supplier_id,status,current_period_end desc);

create table if not exists public.seller_subscription_payments (
    id uuid primary key default gen_random_uuid(),
    subscription_id uuid not null references public.seller_subscriptions(id) on delete cascade,
    supplier_id uuid not null references public.profiles(id) on delete cascade,
    plan_id uuid not null references public.seller_subscription_plans(id),
    paystack_reference text not null unique,
    amount_ngn numeric(12,2) not null check (amount_ngn > 0),
    currency text not null default 'NGN' check (currency = 'NGN'),
    status text not null default 'pending' check (status in ('pending','success','failed')),
    payment_kind text not null default 'initial' check (payment_kind in ('initial','renewal')),
    paid_at timestamptz,
    provider_response jsonb not null default '{}'::jsonb,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now()
);
create index if not exists seller_subscription_payments_supplier_idx
    on public.seller_subscription_payments(supplier_id,created_at desc);

insert into public.seller_subscription_plans
    (code,name,description,amount_ngn,billing_interval,product_limit,featured_products,analytics_enabled,priority_support,sort_order)
values
    ('starter','Starter','Essential tools to launch and manage your Veyora store.',5000,'monthly',20,1,false,false,1),
    ('growth','Growth','More room to grow, with store insights and extra product visibility.',10000,'monthly',100,5,true,false,2),
    ('pro','Pro','The complete seller toolkit with priority support and maximum visibility.',15000,'monthly',500,20,true,true,3)
on conflict (code) do nothing;

alter table public.seller_subscription_plans enable row level security;
alter table public.seller_subscriptions enable row level security;
alter table public.seller_subscription_payments enable row level security;

drop policy if exists "Active seller plans are readable" on public.seller_subscription_plans;
create policy "Active seller plans are readable"
on public.seller_subscription_plans for select to anon, authenticated
using (active or exists (select 1 from public.profiles p where p.id = auth.uid() and p.role = 'admin'));

drop policy if exists "Sellers read own subscriptions" on public.seller_subscriptions;
create policy "Sellers read own subscriptions"
on public.seller_subscriptions for select to authenticated
using (supplier_id = auth.uid() or exists (select 1 from public.profiles p where p.id = auth.uid() and p.role = 'admin'));

drop policy if exists "Sellers read own subscription payments" on public.seller_subscription_payments;
create policy "Sellers read own subscription payments"
on public.seller_subscription_payments for select to authenticated
using (supplier_id = auth.uid() or exists (select 1 from public.profiles p where p.id = auth.uid() and p.role = 'admin'));

-- The Laravel server reads billing records with its service-role key. Do not expose
-- Paystack email tokens or provider payloads through direct client table access.
revoke all on table public.seller_subscriptions from anon, authenticated;
revoke all on table public.seller_subscription_payments from anon, authenticated;
revoke all on table public.seller_subscription_plans from anon, authenticated;

-- Billing state is only changed by trusted server-side Paystack verification/webhooks.
create or replace function public.confirm_seller_subscription_payment(
    p_reference text,
    p_customer_code text default null,
    p_subscription_code text default null,
    p_email_token text default null,
    p_provider_response jsonb default '{}'::jsonb
) returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
    v_payment public.seller_subscription_payments%rowtype;
    v_subscription public.seller_subscriptions%rowtype;
    v_now timestamptz := now();
    v_period_start timestamptz;
begin
    select * into v_payment
    from public.seller_subscription_payments
    where paystack_reference = p_reference
    for update;

    if not found then
        return jsonb_build_object('success', false, 'message', 'Subscription payment reference not found.');
    end if;

    select * into v_subscription
    from public.seller_subscriptions
    where id = v_payment.subscription_id
    for update;

    if not found then
        return jsonb_build_object('success', false, 'message', 'Seller subscription not found.');
    end if;

    if v_payment.status = 'success' then
        return jsonb_build_object('success', true, 'already_processed', true);
    end if;

    update public.seller_subscription_payments
    set status = 'success',
        paid_at = v_now,
        provider_response = coalesce(p_provider_response, '{}'::jsonb),
        updated_at = v_now
    where id = v_payment.id;

    v_period_start := case
        when v_subscription.current_period_end is not null and v_subscription.current_period_end > v_now
            then v_subscription.current_period_end
        else v_now
    end;

    -- A successful plan change supersedes any previous seller subscription.
    update public.seller_subscriptions
    set status = 'cancelled',
        auto_renew = false,
        cancel_at_period_end = false,
        updated_at = v_now
    where supplier_id = v_subscription.supplier_id
      and id <> v_subscription.id
      and status in ('active','past_due');

    update public.seller_subscriptions
    set status = 'active',
        amount_ngn = v_payment.amount_ngn,
        current_period_start = v_period_start,
        current_period_end = v_period_start + interval '1 month',
        grace_until = null,
        cancel_at_period_end = false,
        auto_renew = coalesce(p_subscription_code, paystack_subscription_code) is not null and coalesce(p_email_token, paystack_email_token) is not null,
        paystack_customer_code = coalesce(p_customer_code, paystack_customer_code),
        paystack_subscription_code = coalesce(p_subscription_code, paystack_subscription_code),
        paystack_email_token = coalesce(p_email_token, paystack_email_token),
        last_payment_at = v_now,
        next_payment_at = v_period_start + interval '1 month',
        last_payment_reference = p_reference,
        last_payment_status = 'success',
        updated_at = v_now
    where id = v_subscription.id;

    return jsonb_build_object('success', true, 'subscription_id', v_subscription.id);
end;
$$;

create or replace function public.fail_seller_subscription_payment(
    p_reference text,
    p_provider_response jsonb default '{}'::jsonb
) returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
    v_payment public.seller_subscription_payments%rowtype;
begin
    select * into v_payment from public.seller_subscription_payments
    where paystack_reference = p_reference for update;
    if not found then return jsonb_build_object('success', false, 'message', 'Payment reference not found.'); end if;
    if v_payment.status = 'success' then return jsonb_build_object('success', true, 'already_processed', true); end if;

    update public.seller_subscription_payments
    set status='failed', provider_response=coalesce(p_provider_response,'{}'::jsonb), updated_at=now()
    where id=v_payment.id;

    update public.seller_subscriptions
    set status=case when current_period_end is not null and current_period_end > now() then 'active' else 'expired' end,
        grace_until=null,
        last_payment_status='failed', updated_at=now()
    where id=v_payment.subscription_id;

    return jsonb_build_object('success', true);
end;
$$;

revoke all on function public.confirm_seller_subscription_payment(text,text,text,text,jsonb) from public, anon, authenticated;
revoke all on function public.fail_seller_subscription_payment(text,jsonb) from public, anon, authenticated;
grant execute on function public.confirm_seller_subscription_payment(text,text,text,text,jsonb) to service_role;
grant execute on function public.fail_seller_subscription_payment(text,jsonb) to service_role;

comment on table public.seller_subscription_payments is 'Auditable Paystack payment records for seller subscriptions. NGN only.';


create or replace function public.confirm_seller_subscription_renewal(
    p_subscription_code text,
    p_reference text,
    p_amount_ngn numeric,
    p_provider_response jsonb default '{}'::jsonb
) returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
    v_subscription public.seller_subscriptions%rowtype;
    v_now timestamptz := now();
begin
    select * into v_subscription
    from public.seller_subscriptions
    where paystack_subscription_code = p_subscription_code
    for update;
    if not found then return jsonb_build_object('success', false, 'message', 'Recurring subscription not found.'); end if;

    if exists(select 1 from public.seller_subscription_payments where paystack_reference = p_reference and status = 'success') then
        return jsonb_build_object('success', true, 'already_processed', true);
    end if;
    if round(p_amount_ngn,2) <> round(v_subscription.amount_ngn,2) then
        return jsonb_build_object('success', false, 'message', 'Renewal amount does not match the subscription price.');
    end if;

    insert into public.seller_subscription_payments
        (subscription_id,supplier_id,plan_id,paystack_reference,amount_ngn,status,payment_kind,paid_at,provider_response)
    values
        (v_subscription.id,v_subscription.supplier_id,v_subscription.plan_id,p_reference,p_amount_ngn,'success','renewal',v_now,coalesce(p_provider_response,'{}'::jsonb))
    on conflict (paystack_reference) do update
        set status='success',
            paid_at=excluded.paid_at,
            amount_ngn=excluded.amount_ngn,
            provider_response=excluded.provider_response,
            updated_at=now();

    update public.seller_subscriptions
    set status='active',
        current_period_start=case when current_period_end is not null and current_period_end > v_now then current_period_end else v_now end,
        current_period_end=case when current_period_end is not null and current_period_end > v_now then current_period_end else v_now end + interval '1 month',
        grace_until=null,
        last_payment_at=v_now,
        next_payment_at=case when current_period_end is not null and current_period_end > v_now then current_period_end else v_now end + interval '1 month',
        last_payment_reference=p_reference,
        last_payment_status='success',
        updated_at=v_now
    where id=v_subscription.id;

    return jsonb_build_object('success', true);
end;
$$;

create or replace function public.fail_seller_subscription_renewal(
    p_subscription_code text,
    p_reference text,
    p_provider_response jsonb default '{}'::jsonb
) returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
    v_subscription public.seller_subscriptions%rowtype;
begin
    select * into v_subscription from public.seller_subscriptions
    where paystack_subscription_code=p_subscription_code for update;
    if not found then return jsonb_build_object('success', false, 'message', 'Recurring subscription not found.'); end if;

    if p_reference is not null then
        insert into public.seller_subscription_payments
            (subscription_id,supplier_id,plan_id,paystack_reference,amount_ngn,status,payment_kind,provider_response)
        values
            (v_subscription.id,v_subscription.supplier_id,v_subscription.plan_id,p_reference,v_subscription.amount_ngn,'failed','renewal',coalesce(p_provider_response,'{}'::jsonb))
        on conflict (paystack_reference) do update
            set status=case when seller_subscription_payments.status='success' then 'success' else 'failed' end,
                provider_response=excluded.provider_response,
                updated_at=now();
    end if;

    update public.seller_subscriptions
    set status=case when current_period_end is not null and current_period_end > now() then 'active' else 'past_due' end,
        grace_until=greatest(coalesce(current_period_end,now()),now()) + interval '5 days',
        last_payment_status='failed',
        updated_at=now()
    where id=v_subscription.id;

    return jsonb_build_object('success', true);
end;
$$;

revoke all on function public.confirm_seller_subscription_renewal(text,text,numeric,jsonb) from public, anon, authenticated;
revoke all on function public.fail_seller_subscription_renewal(text,text,jsonb) from public, anon, authenticated;
grant execute on function public.confirm_seller_subscription_renewal(text,text,numeric,jsonb) to service_role;
grant execute on function public.fail_seller_subscription_renewal(text,text,jsonb) to service_role;


create or replace function public.claim_seller_subscription_payment_processing(p_reference text)
returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
    v_payment public.seller_subscription_payments%rowtype;
    v_subscription public.seller_subscriptions%rowtype;
begin
    select * into v_payment from public.seller_subscription_payments
    where paystack_reference=p_reference for update;
    if not found then return jsonb_build_object('claimed',false,'message','Payment reference not found.'); end if;
    if v_payment.status='success' then return jsonb_build_object('claimed',false,'already_processed',true); end if;

    select * into v_subscription from public.seller_subscriptions
    where id=v_payment.subscription_id for update;
    if not found then return jsonb_build_object('claimed',false,'message','Subscription not found.'); end if;

    if v_subscription.last_payment_status='processing'
       and v_subscription.updated_at > now() - interval '5 minutes' then
        return jsonb_build_object('claimed',false,'processing',true);
    end if;

    update public.seller_subscriptions
    set last_payment_status='processing', updated_at=now()
    where id=v_subscription.id;

    return jsonb_build_object('claimed',true);
end;
$$;
revoke all on function public.claim_seller_subscription_payment_processing(text) from public, anon, authenticated;
grant execute on function public.claim_seller_subscription_payment_processing(text) to service_role;
