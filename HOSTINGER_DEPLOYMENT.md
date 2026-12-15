# Veyora Market — Hostinger deployment

This is a Laravel 12 / PHP application. It is **not** a static HTML site; the web entry point is `public/index.php`.

## Required hosting setup
- PHP 8.2+ (PHP 8.4 recommended) and Laravel-required PHP extensions.
- Composer 2 and SSH/Terminal access strongly recommended.
- Set the subdomain `veyora.trustall.online` document root to this project's `public/` directory.
- Keep `.env`, `app/`, `bootstrap/`, `config/`, `database/`, `resources/`, `routes/`, `storage/`, and `vendor/` outside the public web root.

## Deployment steps
1. Upload/extract this project so the Laravel project root is outside `public_html` where possible.
2. Configure the subdomain document root to `<project-root>/public`.
3. From the project root, run `composer install --no-dev --prefer-dist --optimize-autoloader`.
4. Copy `.env.example` to `.env` and set production values. Set `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL=https://veyora.trustall.online`.
5. Set a secure `APP_KEY` (`php artisan key:generate` for a new installation). Never share or commit `.env`.
6. Configure Supabase and Paystack server-side credentials in `.env`. Do not expose secret keys in browser JavaScript.
7. Ensure `storage/` and `bootstrap/cache/` are writable by the PHP process.
8. Run `php artisan optimize:clear` then `php artisan config:cache` and `php artisan view:cache`.
9. Enable HTTPS/SSL for the subdomain and test registration, login, product browsing, checkout, Paystack callback, and admin flows before announcing launch.

## Important
- This archive excludes `vendor/`, `node_modules/`, `.env`, and the empty local SQLite database. Composer dependencies must be installed on the server.
- Supabase is the marketplace data backend. Confirm the correct Supabase project, schema migrations, Auth settings, and production keys before accepting orders.
- Paystack and CJ integrations require valid production credentials and end-to-end testing. A successful deployment does not by itself prove those integrations are live.
- If Hostinger's plan does not permit setting the subdomain document root to `public/`, do not expose the Laravel project root or `.env`. Use Hostinger's supported Laravel deployment layout or a VPS instead.
