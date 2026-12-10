# Delco Tools

Laravel and Vite foundation for Delco's Oracle CCS environment health checks, reporting, and comparisons.

## Stack

Laravel 13 (exact version in composer.lock), PHP 8.5, Composer 2, Blade, Vite 8, Tailwind CSS 4, Node.js 24 LTS, and npm. SQLite locally; a dedicated MySQL application database is recommended on Forge.

## Current scope

Responsive overview and placeholder pages for Health checks, Reports, Comparisons, and Environments. Navigation and the application health endpoint (/up) work. This endpoint checks Laravel's ability to boot, not Oracle CCS health.

No Oracle connection, report ingestion, comparison logic, or authentication is implemented yet. All current pages are public and contain only scaffold content. Add authentication and authorization before introducing client data. The application database is separate from any future Oracle CCS source.

## Local setup

```sh
composer install
cp .env.example .env
php artisan key:generate
```

Create an empty database/database.sqlite file if absent, then:

```sh
php artisan migrate
npm ci --ignore-scripts
npm run build
php artisan serve
```

Open http://localhost:8000. For hot reloading, run `npm run dev` in a second terminal alongside `php artisan serve`.

```sh
php artisan test
npm run build
```

## Laravel Forge deployment

1. Create a Laravel site with **PHP 8.5**, **Node.js 24**, and a dedicated application database.
2. Connect **baconene/DelcoTools**, select **main**, and set the web directory to **/public**.
3. Configure the site's environment using .env.example. Set APP_ENV=production, APP_DEBUG=false, APP_URL to your HTTPS domain, LOG_LEVEL=warning, and SESSION_SECURE_COOKIE=true. Set DB_CONNECTION=mysql and the database host, port, database, username, and password from Forge. Retain database session/cache/queue drivers.
4. Generate APP_KEY once using the site's PHP binary with `artisan key:generate` if Forge has not generated it. Preserve the key on subsequent deployments. Never commit .env or credentials.
5. For standard deployments, paste [deploy/forge.sh](deploy/forge.sh) into Forge's deployment script. Forge provides the FORGE_* variables. For zero-downtime deployments, retain Forge's generated release and activation commands; incorporate dependency installation, asset building, migrations, and cache commands into release preparation instead.
6. Deploy, verify the home page and /up, then enable **Quick Deploy** for automatic deployment on pushes to main.

The script installs locked dependencies, builds Vite assets including build-time dev dependencies, runs migrations, refreshes caches, signals queue workers, and reloads PHP-FPM. Both lockfiles are committed. Generated assets and dependencies are built on the server. Ensure storage and bootstrap/cache are writable by the site user. Enable HTTPS in Forge.

No queue worker or scheduler is needed yet; configure these when jobs or scheduled reports are introduced. GitHub Actions runs checks, but Forge Quick Deploy is independent and does not wait for CI.

## Structure

- config/delco.php: module navigation and placeholder content
- routes/web.php: overview and module routes
- resources/views/components/layout.blade.php: shared workspace layout
- resources/views/dashboard.blade.php: overview
- resources/views/module.blade.php: module empty states
- resources/css/app.css and resources/js/app.js: Vite entry points
- tests/Feature/WorkspaceTest.php: workspace and application health checks

Replace placeholder routes with dedicated controllers, services, validation, policies, and views as future requirements are defined.
