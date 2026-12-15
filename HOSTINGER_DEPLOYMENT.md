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
8. Manual-product delivery is receiver-paid: buyers pay the product through Paystack and pay the logistics provider when the package arrives. The order-level estimate is ₦2,500 for Ibadan and ₦5,000 for other Oyo State destinations. Other locations require a seller-set estimate and manual courier confirmation before dispatch. No Google Maps API key or billing account is required.
9. CJ supplier freight remains prepaid where required by CJ. In mixed carts, prepaid CJ freight is included in the Paystack amount while manual-product delivery is recorded separately as due on arrival.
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


## PWA and OneSignal setup
- Veyora includes an installable web app manifest at `/manifest.webmanifest` and a root-scoped `/OneSignalSDKWorker.js` service worker. Serve the site over HTTPS; push notifications and installation prompts require a secure context.
- The OneSignal worker is shared with the Veyora offline shell so two root-scoped service workers do not compete.
- Create a Web Push app in OneSignal for `https://veyorastore.online` and set `ONESIGNAL_APP_ID` in Hostinger's server-side `.env`. The App ID is public configuration; never expose `ONESIGNAL_REST_API_KEY` in browser code.
- For email subscriptions, configure and verify an email sending domain and sender in OneSignal. Set `ONESIGNAL_REST_API_KEY` server-side only before enabling server-triggered email campaigns. Users must explicitly opt in to push and email updates.
- After changing environment variables, clear and rebuild Laravel's config cache. Do not commit production credentials.
- Offline support is a lightweight cached shell, not offline checkout: account, payment, supplier, and order operations still require a live connection.
- For a stale mobile login 404, run `php artisan optimize:clear` and verify `php artisan route:list --path=login` on the deployed Hostinger release. The source already defines the named GET and POST login routes; if the error persists, capture the exact failing URL and response.
