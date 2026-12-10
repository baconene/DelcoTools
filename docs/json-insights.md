# JSON insights

## Approach

This feature runs in the existing Laravel 13 / PHP 8.5 application. It does not downgrade the app to the Laravel 11 baseline in the original brief. An authenticated user uploads JSON files to a private local disk. A normalizer detects export shapes, aligns case-insensitive column names, flattens nested values, trims CHAR padding, and normalizes numbers and dates. Column profiles and normalized rows are stored together in the uploads table's JSON column. Reloads use that stored result, not the original file.

Profiles select status, weight, date, measure, identifier, and text roles. Counts use the first eligible count/quantity column in source order. Other count columns retain the weight role but are not combined into the selected weight. Measures sum the supplied values once; aggregated amounts are never multiplied by counts. The main status is switchable. Cards, cross-tabs, charts, and at most eight severity-ordered insights describe the full dataset. Card selection, search, date range, sort, pagination, and CSV export affect the table.

## Installation

The dependency and lockfile are already updated. On a fresh checkout:

```sh
composer install
npm ci --ignore-scripts
npm run build
php artisan migrate --force
php artisan delco:create-user user@example.com --name="User Name"
```

Sign-in is controlled by `INSIGHTS_REQUIRE_LOGIN` (config `insights.require_login`) and is **off by default for now**. With it off, `/insights` is open, `/login` returns 404, and uploads are tied to a random token in the browser session: another browser or a cleared session cannot open them. Anyone who can reach the site can upload, so restrict access at the network or Forge level if the site is public. With it on, the account command prompts for and confirms a password; no default production account or password is supplied. Open `/login`, then `/insights`. Public registration is intentionally absent. Sessions are rotated at login and invalidated at logout, and login attempts are rate-limited.

The added runtime Composer package is `halaxa/json-machine:^1.2`. If porting this feature to another project, install it with:

```sh
composer require halaxa/json-machine:^1.2
```

Chart.js 4.5.1 and Alpine.js 3.15.2 load from version-pinned jsDelivr URLs with SHA-384 integrity checks and no-referrer policy. Tailwind uses the app's existing Vite pipeline. There are no external data-analysis, AI, or telemetry calls. Script libraries are downloaded to the browser, and chart data stays within the page. Accessible chart-data tables remain available if the CDN cannot load.

## Scheduling and Forge

The scheduler registration is already in routes/console.php:

```php
Schedule::command('uploads:purge')->everyMinute()->withoutOverlapping();
```

Enable the scheduler in Forge or configure one cron entry, replacing the PHP binary and site path with your own:

```cron
* * * * * cd /home/forge/your-site && /usr/bin/php8.5 artisan schedule:run >> /dev/null 2>&1
```

Manual execution:

```sh
php artisan uploads:purge
php artisan schedule:list
```

Expired uploads become inaccessible at the 24-hour deadline. Physical deletion occurs on the next scheduler run (normally within one minute). The command deletes raw files and the database rows containing parsed data; it also removes abandoned files older than the retention window. A storage failure leaves the corresponding database row for a retry and returns a failing exit code. Monitor the scheduler in production.

Use `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, and `SESSION_SECURE_COOKIE=true`. Keep the application database and storage private. No upload endpoint exposes raw files. The original filename is metadata only; the stored filename is a UUID. Views escape content, Chart.js payloads use Laravel's safe JS encoding, and CSV cells beginning with spreadsheet formula prefixes are prefixed with an apostrophe. Database user deletion is restricted while uploads exist so raw files cannot silently become orphaned.

For the default five 20 MB files per request:

- PHP: `upload_max_filesize=20M`, `post_max_size=110M`, `max_file_uploads=5`, `memory_limit=512M`, `max_execution_time=120`.
- Nginx: `client_max_body_size 110m`, with a FastCGI read timeout that accommodates processing.
- MySQL: provision `max_allowed_packet` large enough for profiled JSON (for example 128 MB) and monitor actual dataset sizes.
- Give the site user write access to storage and bootstrap/cache. Keep the document root at public/.
- Align database backups, snapshots, file backups, and log retention with the client-data policy. The purge command cannot erase copies held in external backups.

## Limits and interpretation

config/insights.php defines upload size, file count, 24-hour retention, 50-row table pagination, 100,000 source rows per file, 500 columns, and 1,000,000 normalized cells per dataset. These resource guards return friendly validation errors instead of silently truncating data.

Files over 5 MB use JSON Machine's incremental file decoder, with a streaming whole-document boundary/depth validation pass. Plain arrays are consumed row by row. Wrapped structures are decoded incrementally and materialized for shape detection; profiling, filtering, sorting, and JSON-column persistence hold the bounded dataset in memory. This is not a constant-memory analytics engine. Benchmark representative exports before increasing limits or processing substantially larger datasets.

Dates are interpreted in UTC when no timezone is supplied; explicit offsets are converted to UTC. ISO dates/times and DD-MON-YY are accepted with calendar validation. Two-digit years follow PHP's 00–69 => 2000–2069, 70–99 => 1970–1999 convention. Malformed values in hinted date columns are retained, flagged, and excluded from date charts and date filters. The first date column drives summary/date filters. Timelines fill missing days with zeros and switch to Monday-start weeks beyond 60 days. Extremely wide timelines beyond the configured period limit are omitted rather than allocating unbounded buckets.

Count weights must be non-negative integers; null weights contribute zero. Zero-weight datasets show zero totals and no empty charts. Weighted totals above JavaScript's exact-integer range are rejected. Numeric strings with leading zeroes or more than 15 digits remain strings to preserve identifiers/precision. Non-identifier numeric values are converted only when the complete string matches a valid numeric format; malformed grouping is retained as text. Amounts display two decimals. CSV exports normalized raw values instead of presentation separators, with dates in ISO UTC.

Distinct-value counts are structural, not weighted. Empty percentages and category frequencies are weighted. Pagination counts source rows, while the matching-record total above the table is weighted. Outlier statistics operate on supplied measure observations (including aggregated measure values); they do not expand grouped rows into invented raw observations. Exact duplicate normalized rows remain in totals and produce a warning.

## Extending the feature

### Add a status keyword

Add a case-insensitive word or phrase to `colours.danger`, `colours.warning`, or `colours.success` in config/insights.php. Whole-word matching avoids treating INACTIVE as ACTIVE. Empty values are always danger; N in a `_sw` column is danger; Y/N display as Yes/No. Unmatched values are neutral. Change chart colors in `palette`.

### Change thresholds

Edit upload limits, retention, date-detection ratio, cardinality rules, empty percentage, concentration ratio, weekday ratio, timeline thresholds, or the IQR/standard-deviation settings in config/insights.php. Rebuild Laravel's configuration cache when deploying:

```sh
php artisan config:cache
```

Profiles are saved at upload time. To apply changed role-detection or normalization rules to an existing file, upload it again. Insight thresholds and color keywords are applied when the dashboard is rendered.

### Add an insight rule

Add a computed rule to InsightEngine::generate using `$add('info'|'warning'|'critical', $text, 'stable_rule_name')`. Use ColumnProfiler::weight for record counts and derive every number from the dataset. The engine sorts by severity and truncates to max_insights. Add fixture-backed assertions in tests/Feature/JsonInsightsTest.php. Do not send customer values to external services.

### Add authentication integrations

AuthController currently provides local invitation-only sign-in. The existing User model and standard Laravel auth middleware can be integrated with your chosen identity provider later without changing upload ownership checks.

## Verification

```sh
php artisan test --compact
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

The fixture suite covers all four shapes, multiple result sets, case matching, CHAR padding, nested flattening, safe numeric conversion, Y/N, weighted cards/cross-tabs/nulls, invalid JSON, strict streamed validation, actual files over 5 MB, empty shapes, missing date periods, weekly grouping, concentration, IQR and standard-deviation outliers, data-quality rules, ownership, authentication, escaping, CSV formulas, filtering/sorting/pagination, upload limits, atomic multi-file failure cleanup, and retention.
