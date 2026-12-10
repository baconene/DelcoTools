# Delco Tools

Laravel and Vite foundation for Delco's Oracle CCS environment health checks, reporting, and comparisons.

## Stack

Laravel 13 (exact version in composer.lock), PHP 8.5, Composer 2, Blade, Vite 8, Tailwind CSS 4, Node.js 24 LTS, and npm. SQLite locally; a dedicated MySQL application database is recommended on Forge.

## Current scope

Responsive overview and placeholder pages for Health checks, Reports, Comparisons, and Environments. Navigation and the application health endpoint (/up) work. This endpoint checks Laravel's ability to boot, not Oracle CCS health.

The **JSON insights** module is implemented: authenticated multi-file upload, automatic profiling, weighted status cards, cross-tabs, charts, rule-based insights, filtered tables, and CSV export. Uploads expire after 24 hours. **Every page requires sign-in** (`DELCO_REQUIRE_LOGIN=true`, the default). Only `/login`, the `/up` health check and static files in `public/` (such as `public/presentations/`) are open. Accounts are invitation-only: run `php artisan delco:create-user user@example.com --name="User Name"` and enter the password at the prompt, or, where no prompt is available (Forge Commands), prefix it with `DELCO_USER_PASSWORD='...'` for that one command. `DELCO_REQUIRE_LOGIN=false` opens the workspace for local demos and ties uploads to the browser session.

**Presentations** (`/library/presentations`, sign-in required) lists every standalone page in `public/presentations` with its public link; those files open without sign-in. Add a file there and deploy; optional titles and summaries go in `config/delco.php` under `presentations`. Never give a public folder the same name as a route (nginx answers 403). The other module pages remain placeholders. There is no direct Oracle connection or environment-to-environment comparison yet. The application database is separate from any future Oracle CCS source. See [the JSON insights guide](docs/json-insights.md) for setup, limits, security, and extension instructions.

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

Enable Forge's scheduler to run `php artisan schedule:run` every minute using the site's PHP binary and working directory. The registered `uploads:purge` command deletes expired files and parsed data; expired uploads are inaccessible even before the next purge. No queue worker is required. GitHub Actions runs checks, but Forge Quick Deploy is independent and does not wait for CI.

For multi-file uploads, set PHP `upload_max_filesize=20M`, `post_max_size=110M`, `max_file_uploads=5`, `memory_limit=512M`, and `max_execution_time=120`; set Nginx `client_max_body_size 110m` and an appropriate FastCGI timeout. Reload services after changing their configuration. See the insights guide for MySQL packet size and backup-retention considerations.

## Structure

- config/delco.php: module navigation and placeholder content
- routes/web.php: overview and module routes
- resources/views/components/layout.blade.php: shared workspace layout
- resources/views/dashboard.blade.php: overview
- resources/views/module.blade.php: module empty states
- resources/css/app.css and resources/js/app.js: Vite entry points
- tests/Feature/WorkspaceTest.php: workspace and application health checks

Replace placeholder routes with dedicated controllers, services, validation, policies, and views as future requirements are defined.
