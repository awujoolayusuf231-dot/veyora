# Veyora Market — Hostinger deployment

This is a Laravel 12 / PHP application. It is **not** a static HTML site; the web entry point is `public/index.php`.

## Required hosting setup
- PHP 8.4.1+ (required by the currently locked Symfony 8.2 packages) and Laravel-required PHP extensions.
- Composer 2 and SSH/Terminal access strongly recommended.
- Set the domain `veyorastore.online` document root to this project's `public/` directory.
- Keep `.env`, `app/`, `bootstrap/`, `config/`, `database/`, `resources/`, `routes/`, `storage/`, and `vendor/` outside the public web root.

## Deployment steps
1. Upload/extract this project so the Laravel project root is outside `public_html` where possible.
2. Configure the domain document root to `<project-root>/public`.
3. From the project root, run `composer install --no-dev --prefer-dist --optimize-autoloader`.
4. The production frontend assets are committed under `public/build/`, so Node.js is not required on the hosting plan. Whenever frontend source changes, run `npm ci --include=dev` and `npm run build` before committing and pushing.
5. Copy `.env.example` to `.env` and set production values. Set `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL=https://veyorastore.online`.
6. Set a secure `APP_KEY` (`php artisan key:generate` for a new installation). Never share or commit `.env`.
7. Configure Supabase and Paystack server-side credentials in `.env`. Do not expose secret keys in browser JavaScript.
8. For delivery pricing outside Oyo State, configure `GOOGLE_MAPS_DISTANCE_MATRIX_KEY` and enable the Google Distance Matrix API with billing. Set `VEYORA_SHIPPING_ORIGIN`, `VEYORA_SHIPPING_BASE_FEE_NGN`, and `VEYORA_SHIPPING_PER_KM_NGN` to your approved dispatch origin and rates. Without the Google key, a seller-set product shipping estimate is used as the fallback.
9. Nigerian manual products use a single order-level fee: ₦2,500 for Ibadan and ₦5,000 for other Oyo State destinations. CJ shipping continues to use CJ freight quotes. International manual products require a seller-set shipping estimate until a courier aggregator is connected.
10. Run `php artisan storage:link` once so uploaded product images are publicly served, and ensure `storage/` and `bootstrap/cache/` are writable by the PHP process.
11. Run `php artisan optimize:clear` then `php artisan config:cache` and `php artisan view:cache`.
12. Enable HTTPS/SSL for `veyorastore.online` and test registration, login, product browsing, checkout, Paystack callback, and admin flows before announcing launch.

## Important
- Git excludes `vendor/`, `node_modules/`, and `.env`; install Composer dependencies on the server. `public/build/` is committed and must contain Vite's manifest.
- `database/database.sqlite` is an empty local placeholder, not a production data store. Marketplace data is accessed through Supabase.
- `public/.htaccess` routes Apache requests through Laravel. Confirm that `mod_rewrite` is enabled and the subdomain document root points to `public/`.
- Supabase is the marketplace data backend. Confirm the correct Supabase project, schema migrations, Auth settings, and production keys before accepting orders.
- Paystack and CJ integrations require valid production credentials and end-to-end testing. A successful deployment does not by itself prove those integrations are live.
- If Hostinger's plan does not permit setting the subdomain document root to `public/`, do not expose the Laravel project root or `.env`. Use Hostinger's supported Laravel deployment layout or a VPS instead.
