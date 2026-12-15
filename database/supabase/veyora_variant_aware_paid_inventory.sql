-- Applied to the Veyora Ecommerce-Platform Supabase project.
-- Payment confirmation now validates and deducts both aggregate product stock and
-- the exact selected CJ variant stock. Function remains service_role-only.
create or replace function public.confirm_paid_order_and_deduct_stock(p_order_id uuid)
returns jsonb
language plpgsql
security definer
set search_path = public, pg_temp
as $$
declare
    v_order public.orders%rowtype;
    v_product record;
    v_variant record;
    v_available integer;
    v_variant_available integer;
    v_variant_available_total integer;
    v_variant_data jsonb;
    v_product_ok boolean;
    v_all_available boolean := true;
begin
    select * into v_order from public.orders where id = p_order_id for update;
    if not found then raise exception 'Order not found'; end if;

    if v_order.payment_status = 'paid' then
        return jsonb_build_object('success', true, 'already_processed', true,
            'stock_fulfilled', not exists (
                select 1 from public.inventory_fulfillment_issues
                where order_id = p_order_id and issue_status = 'open'
            ));
    end if;

    for v_product in
        select oi.product_id, max(oi.product_name) as product_name,
               sum(oi.quantity)::integer as quantity
        from public.order_items oi
        where oi.order_id = p_order_id and oi.product_id is not null
        group by oi.product_id order by oi.product_id
    loop
        select p.stock_quantity, p.source_variant_data
          into v_available, v_variant_data
        from public.products p where p.id = v_product.product_id for update;

        if not found then
            v_available := 0;
            v_all_available := false;
            insert into public.inventory_fulfillment_issues
                (order_id, product_id, product_name, requested_quantity, available_quantity)
            values (p_order_id, v_product.product_id, v_product.product_name, v_product.quantity, 0)
            on conflict (order_id, product_id) do update set
                requested_quantity = excluded.requested_quantity,
                available_quantity = excluded.available_quantity,
                issue_status = 'open', resolved_at = null;
            continue;
        end if;

        v_product_ok := coalesce(v_available, 0) >= v_product.quantity;
        v_variant_available_total := 0;

        if exists (
            select 1 from public.order_items oi
            where oi.order_id = p_order_id and oi.product_id = v_product.product_id
              and oi.source_provider = 'cj' and oi.supplier_variant_id is null
        ) then
            v_product_ok := false;
        end if;

        for v_variant in
            select oi.supplier_variant_id, sum(oi.quantity)::integer as quantity
            from public.order_items oi
            where oi.order_id = p_order_id and oi.product_id = v_product.product_id
              and oi.supplier_variant_id is not null
            group by oi.supplier_variant_id
        loop
            select coalesce((variant_row->>'stock')::integer, 0)
              into v_variant_available
            from jsonb_array_elements(coalesce(v_variant_data, '[]'::jsonb)) as variant_row
            where variant_row->>'id' = v_variant.supplier_variant_id
            limit 1;
            if not found then v_variant_available := 0; end if;

            v_variant_available_total := v_variant_available_total + greatest(0, coalesce(v_variant_available, 0));
            if coalesce(v_variant_available, 0) < v_variant.quantity then
                v_product_ok := false;
            end if;
        end loop;

        if not v_product_ok then
            v_all_available := false;
            insert into public.inventory_fulfillment_issues
                (order_id, product_id, product_name, requested_quantity, available_quantity)
            values (
                p_order_id, v_product.product_id, v_product.product_name, v_product.quantity,
                case when exists (
                    select 1 from public.order_items oi
                    where oi.order_id = p_order_id and oi.product_id = v_product.product_id
                      and oi.supplier_variant_id is not null
                ) then least(coalesce(v_available, 0), v_variant_available_total)
                  else coalesce(v_available, 0) end
            )
            on conflict (order_id, product_id) do update set
                requested_quantity = excluded.requested_quantity,
                available_quantity = excluded.available_quantity,
                issue_status = 'open', resolved_at = null;
        end if;
    end loop;

    if v_all_available then
        for v_product in
            select oi.product_id, sum(oi.quantity)::integer as quantity
            from public.order_items oi
            where oi.order_id = p_order_id and oi.product_id is not null
            group by oi.product_id order by oi.product_id
        loop
            update public.products set stock_quantity = stock_quantity - v_product.quantity,
                updated_at = now() where id = v_product.product_id;
        end loop;

        for v_variant in
            select oi.product_id, oi.supplier_variant_id, sum(oi.quantity)::integer as quantity
            from public.order_items oi
            where oi.order_id = p_order_id and oi.product_id is not null
              and oi.supplier_variant_id is not null
            group by oi.product_id, oi.supplier_variant_id
            order by oi.product_id, oi.supplier_variant_id
        loop
            update public.products p
            set source_variant_data = (
                select jsonb_agg(
                    case when variant_row->>'id' = v_variant.supplier_variant_id then
                        jsonb_set(variant_row, '{stock}',
                            to_jsonb(greatest(0, coalesce((variant_row->>'stock')::integer, 0) - v_variant.quantity)), true)
                    else variant_row end
                )
                from jsonb_array_elements(coalesce(p.source_variant_data, '[]'::jsonb)) as variant_row
            ), updated_at = now()
            where p.id = v_variant.product_id;
        end loop;

        update public.inventory_fulfillment_issues
        set issue_status = 'resolved', resolved_at = now()
        where order_id = p_order_id and issue_status = 'open';
    end if;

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
