-- Phase 4: seller account classification and verification workflow.
-- Additive only: preserves existing supplier profiles and their current status.
alter table public.supplier_profiles
    add column if not exists account_type text not null default 'business',
    add column if not exists legal_name text,
    add column if not exists business_registration_number text,
    add column if not exists identity_document_path text,
    add column if not exists business_document_path text,
    add column if not exists verification_submitted_at timestamptz,
    add column if not exists verification_reviewed_at timestamptz,
    add column if not exists verification_reviewed_by uuid references auth.users(id),
    add column if not exists verification_notes text;

alter table public.supplier_profiles
    drop constraint if exists supplier_profiles_account_type_check;
alter table public.supplier_profiles
    add constraint supplier_profiles_account_type_check
    check (account_type in ('individual', 'business'));

create index if not exists supplier_profiles_verification_queue_idx
    on public.supplier_profiles (verification_status, verification_submitted_at);

-- Prevent authenticated suppliers from granting themselves verification or
-- editing admin review fields directly through the Supabase REST API.
create or replace function public.guard_supplier_verification_fields()
returns trigger
language plpgsql
security invoker
set search_path = public
as $$
begin
    if coalesce(auth.role(), '') <> 'service_role' then
        if tg_op = 'INSERT' then
            -- A newly created supplier profile can never self-approve.
            new.verification_status := 'pending';
            new.verification_submitted_at := coalesce(new.verification_submitted_at, now());
            new.verification_reviewed_at := null;
            new.verification_reviewed_by := null;
            new.verification_notes := null;
        else
            if new.verification_status is distinct from old.verification_status
               or new.verification_reviewed_at is distinct from old.verification_reviewed_at
               or new.verification_reviewed_by is distinct from old.verification_reviewed_by
               or new.verification_notes is distinct from old.verification_notes then
                raise exception 'Supplier verification decisions can only be changed by marketplace administrators.';
            end if;

            if new.account_type is distinct from old.account_type
               or new.legal_name is distinct from old.legal_name
               or new.business_registration_number is distinct from old.business_registration_number
               or new.identity_document_path is distinct from old.identity_document_path
               or new.business_document_path is distinct from old.business_document_path
               or new.business_name is distinct from old.business_name
               or new.country is distinct from old.country
               or new.supplier_type is distinct from old.supplier_type
               or new.business_email is distinct from old.business_email
               or new.phone is distinct from old.phone
               or new.business_address is distinct from old.business_address then
                new.verification_status := 'pending';
                new.verification_submitted_at := now();
                new.verification_reviewed_at := null;
                new.verification_reviewed_by := null;
                new.verification_notes := null;
            end if;
        end if;
    end if;
    return new;
end;
$$;

drop trigger if exists guard_supplier_verification_fields on public.supplier_profiles;
create trigger guard_supplier_verification_fields
before insert or update on public.supplier_profiles
for each row execute function public.guard_supplier_verification_fields();

comment on column public.supplier_profiles.identity_document_path is
    'Private Laravel storage path; never expose through a public URL.';
comment on column public.supplier_profiles.business_document_path is
    'Private Laravel storage path; never expose through a public URL.';
