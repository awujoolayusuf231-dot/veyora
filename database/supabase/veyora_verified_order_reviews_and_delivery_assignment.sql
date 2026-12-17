-- Verified buyer/seller reviews and flexible, manually assigned delivery partners.
-- Additive migration: preserves existing products, orders, reviews and shipment records.

alter table public.orders
    add column if not exists delivery_provider text,
    add column if not exists delivery_assigned_name text,
    add column if not exists delivery_assigned_phone text;

comment on column public.orders.delivery_provider is 'Name of the logistics company or delivery provider assigned manually to this order.';
comment on column public.orders.delivery_assigned_name is 'Name of the individual driver or delivery contact assigned to this order.';
comment on column public.orders.delivery_assigned_phone is 'Phone/WhatsApp contact for the assigned delivery person.';

create table if not exists public.order_reviews (
    id uuid primary key default gen_random_uuid(),
    order_id uuid not null references public.orders(id) on delete cascade,
    reviewer_id uuid not null references public.profiles(id) on delete restrict,
    reviewee_id uuid not null references public.profiles(id) on delete restrict,
    reviewer_role text not null check (reviewer_role in ('buyer','seller')),
    reviewee_role text not null check (reviewee_role in ('buyer','seller')),
    reviewer_name text not null,
    rating smallint not null check (rating between 1 and 5),
    review text check (review is null or char_length(review) <= 2000),
    verified_delivery boolean not null default true,
    created_at timestamptz not null default now(),
    constraint order_reviews_not_self_check check (reviewer_id <> reviewee_id),
    constraint order_reviews_role_pair_check check (
        (reviewer_role = 'buyer' and reviewee_role = 'seller')
        or (reviewer_role = 'seller' and reviewee_role = 'buyer')
    ),
    constraint order_reviews_one_per_order_pair unique (order_id, reviewer_id, reviewee_id, reviewer_role)
);

create index if not exists order_reviews_reviewee_rating_idx
    on public.order_reviews (reviewee_id, reviewer_role, created_at desc);
create index if not exists order_reviews_order_idx
    on public.order_reviews (order_id, created_at desc);

create or replace function public.guard_verified_order_review()
returns trigger
language plpgsql
security definer
set search_path = public
as $$
declare
    order_customer uuid;
    order_status text;
    order_payment_status text;
    actual_reviewer_name text;
    supplier_match boolean;
begin
    select customer_id, status, payment_status
      into order_customer, order_status, order_payment_status
      from public.orders
     where id = new.order_id;

    if not found or order_status <> 'delivered' or order_payment_status <> 'paid' then
        raise exception 'Reviews are only allowed after a paid order is successfully delivered.';
    end if;

    select nullif(btrim(full_name), '')
      into actual_reviewer_name
      from public.profiles
     where id = new.reviewer_id;

    if actual_reviewer_name is null then
        raise exception 'A registered profile name is required before submitting a review.';
    end if;

    new.reviewer_name := actual_reviewer_name;
    new.verified_delivery := true;
    new.created_at := coalesce(new.created_at, now());

    if new.reviewer_role = 'buyer' then
        if new.reviewer_id <> order_customer or new.reviewee_role <> 'seller' then
            raise exception 'Only the buyer can review a seller for this order.';
        end if;
        select exists (
            select 1 from public.order_items
             where order_id = new.order_id and supplier_id = new.reviewee_id
        ) into supplier_match;
        if not supplier_match then
            raise exception 'This seller did not supply any item in this order.';
        end if;
    elsif new.reviewer_role = 'seller' then
        if new.reviewee_id <> order_customer or new.reviewee_role <> 'buyer' then
            raise exception 'A seller can only review the buyer for their own delivered order.';
        end if;
        select exists (
            select 1 from public.order_items
             where order_id = new.order_id and supplier_id = new.reviewer_id
        ) into supplier_match;
        if not supplier_match then
            raise exception 'Only a seller who supplied an item in this order can review the buyer.';
        end if;
    else
        raise exception 'Invalid reviewer role.';
    end if;

    return new;
end;
$$;

drop trigger if exists order_reviews_validate_insert on public.order_reviews;
create trigger order_reviews_validate_insert
before insert on public.order_reviews
for each row execute function public.guard_verified_order_review();

create or replace function public.prevent_order_review_mutation()
returns trigger
language plpgsql
set search_path = public
as $$
begin
    raise exception 'Verified order reviews cannot be edited or deleted.';
end;
$$;

drop trigger if exists order_reviews_immutable on public.order_reviews;
create trigger order_reviews_immutable
before update or delete on public.order_reviews
for each row execute function public.prevent_order_review_mutation();

alter table public.order_reviews enable row level security;
drop policy if exists order_reviews_public_read on public.order_reviews;
create policy order_reviews_public_read on public.order_reviews
    for select to anon, authenticated using (true);

grant select on public.order_reviews to anon, authenticated;
grant all on public.order_reviews to service_role;

notify pgrst, 'reload schema';
