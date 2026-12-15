-- Run this migration in the Ecommerce-Platform Supabase SQL Editor.
-- Payment confirmation and stock deduction happen in one database transaction.
create table if not exists public.inventory_fulfillment_issues (
    id uuid primary key default gen_random_uuid(),
    order_id uuid not null references public.orders(id) on delete cascade,
    product_id uuid references public.products(id) on delete set null,
    product_name text not null,
    requested_quantity integer not null,
    available_quantity integer not null,
    issue_status text not null default 'open' check (issue_status in ('open','resolved')),
    created_at timestamptz not null default now(),
    resolved_at timestamptz,
    unique (order_id, product_id)
);

alter table public.inventory_fulfillment_issues enable row level security;
revoke all on public.inventory_fulfillment_issues from anon, authenticated;
grant all on public.inventory_fulfillment_issues to service_role;

create or replace function public.confirm_paid_order_and_deduct_stock(p_order_id uuid)
returns jsonb
language plpgsql
security definer
set search_path = public, pg_temp
as $$
declare
    v_order public.orders%rowtype;
    v_item record;
    v_available integer;
    v_all_available boolean := true;
begin
    select * into v_order from public.orders where id = p_order_id for update;
    if not found then raise exception 'Order not found'; end if;

    -- Idempotency: Paystack callbacks and webhooks may both arrive.
    if v_order.payment_status = 'paid' then
        return jsonb_build_object('success', true, 'already_processed', true, 'stock_fulfilled', not exists (
            select 1 from public.inventory_fulfillment_issues where order_id = p_order_id and issue_status = 'open'
        ));
    end if;

    -- Lock every product row before checking stock to prevent overselling.
    for v_item in
        select oi.product_id, max(oi.product_name) as product_name, sum(oi.quantity)::integer as quantity
        from public.order_items oi
        where oi.order_id = p_order_id and oi.product_id is not null
        group by oi.product_id
        order by oi.product_id
    loop
        select stock_quantity into v_available
        from public.products where id = v_item.product_id for update;
        if not found or coalesce(v_available, 0) < v_item.quantity then
            v_all_available := false;
            insert into public.inventory_fulfillment_issues
                (order_id, product_id, product_name, requested_quantity, available_quantity)
            values (p_order_id, v_item.product_id, v_item.product_name, v_item.quantity, coalesce(v_available, 0))
            on conflict (order_id, product_id) do update set
                requested_quantity = excluded.requested_quantity,
                available_quantity = excluded.available_quantity,
                issue_status = 'open', resolved_at = null;
        end if;
    end loop;

    if v_all_available then
        for v_item in
            select oi.product_id, sum(oi.quantity)::integer as quantity
            from public.order_items oi
            where oi.order_id = p_order_id and oi.product_id is not null
            group by oi.product_id
            order by oi.product_id
        loop
            update public.products
            set stock_quantity = stock_quantity - v_item.quantity,
                updated_at = now()
            where id = v_item.product_id;
        end loop;
        update public.inventory_fulfillment_issues
        set issue_status = 'resolved', resolved_at = now()
        where order_id = p_order_id and issue_status = 'open';
    end if;

    -- Payment remains recorded even if stock changed during checkout; those orders
    -- stay pending for admin resolution rather than silently disappearing.
    update public.orders
    set payment_status = 'paid',
        status = case when v_all_available then 'processing' else 'pending' end,
        paid_at = coalesce(paid_at, now())
    where id = p_order_id;

    return jsonb_build_object('success', true, 'already_processed', false, 'stock_fulfilled', v_all_available);
end;
$$;

revoke all on function public.confirm_paid_order_and_deduct_stock(uuid) from public, anon, authenticated;
grant execute on function public.confirm_paid_order_and_deduct_stock(uuid) to service_role;
