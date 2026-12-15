-- Adds optional manual catalogue galleries and size/colour options.
-- Existing product rows and supplier ownership are preserved.
alter table public.products
  add column if not exists gallery_images jsonb not null default '[]'::jsonb,
  add column if not exists manual_variants jsonb not null default '[]'::jsonb;

comment on column public.products.gallery_images is 'Array of additional product image URLs for manual catalogue listings.';
comment on column public.products.manual_variants is 'Array of manual size, colour or other selectable options.';
