-- Phase 5.1: allow customer accounts to submit and maintain their own seller applications.
-- The existing verification trigger continues to force all applicant-controlled
-- inserts/edits back to pending and clears administrator review fields.
drop policy if exists "Suppliers create own business profile" on public.supplier_profiles;
create policy "Customers and suppliers submit own seller application"
on public.supplier_profiles
for insert
to authenticated
with check (
    id = (select auth.uid())
    and private.current_user_role() in ('customer', 'supplier', 'admin')
);

drop policy if exists "Suppliers update own business profile" on public.supplier_profiles;
create policy "Customers and suppliers update own seller application"
on public.supplier_profiles
for update
to authenticated
using (
    id = (select auth.uid())
    and private.current_user_role() in ('customer', 'supplier', 'admin')
)
with check (
    id = (select auth.uid())
    and private.current_user_role() in ('customer', 'supplier', 'admin')
);
