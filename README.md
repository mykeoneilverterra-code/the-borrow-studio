# The Borrow Studio

A Laravel dress rental management system for WEBDEV3. Customers browse and reserve as guests; studio personnel use a protected administrative workspace. MySQL is the operational source of truth; Google Sheets is an optional synchronization destination.

## Features

- Guest collection, occasion/size/color filters, availability, reservations and booking tracking.
- Courier delivery and return; offline payment and deposit recording by authorized staff.
- Owner, Manager and Staff accounts; owner-controlled staff creation, login/logout and password recovery.
- Dress and category management, multiple occasion assignments through `category_dress`, validation, policies and middleware.
- Google Apps Script webhook via Laravel HTTP Client; read-only API connection diagnostics.
- Gmail SMTP optional for actual password recovery mail.

## Rental policy

PHP 500 for three calendar days, PHP 200 per extra day, PHP 1,000 refundable deposit; maximum 14 days under the current configuration. Payment recording does not transfer funds. Do not record fictitious payments or refunds in business data.

## Requirements

PHP 8.3+ with Composer and the extensions required by `composer.lock` (including PDO SQLite for tests and PDO MySQL for MySQL); Node.js 20.19+ in the 20.x series or 22.12+; npm; Git. Laravel 13, Blade, Vite, Tailwind CSS. Use a separate database for evaluation.

## Fresh local installation

Clone the repository from GitHub (use the actual repository URL), enter its directory, and run the following **only in a new clone with a new database**:

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
npm ci
npm run build
php artisan migrate --seed
php artisan storage:link
php artisan borrow:create-admin
php artisan serve
```

The default example uses SQLite, log mail and disabled external credentials. For MySQL, create a new empty demo database first, then set `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` in the new `.env` before migrating. Do not run these initialization commands against an existing business installation. The administrator command prompts for name, email and a strong password (at least 12 characters, mixed case, numbers and symbols); the first owner is created interactively. No shared default password is supplied. Use your own demo account. If the storage link already exists, inspect it rather than replacing it blindly.

## Access

- Storefront: `http://127.0.0.1:8000/`
- Collection: `/collection`
- Booking tracking: `/booking/track`
- Staff login: `/admin/login`
- Admin dashboard: `/admin`
- Dress inventory: `/admin/dresses`
- Categories: `/admin/categories`
- Studio settings: `/admin/studio/settings`

## Optional integrations

For Google Sheets, use a separate test spreadsheet, deploy the matching Apps Script from `google-apps-script/` (choose one version, not both), configure its `WEBHOOK_SECRET` script property and set `GOOGLE_SHEETS_WEBHOOK_URL` and `GOOGLE_SHEETS_WEBHOOK_SECRET` in local `.env`. Redeploy a new version after editing. Run `php artisan optimize:clear` then `php artisan borrow:sheets-check`. This verifies metadata access, not booking writes. Never expose credentials or customer data. For Gmail SMTP, configure the mail host, port, scheme, username, app password and sender locally; default log mail is sufficient for local reset testing. Reset URLs use `APP_URL`; set an HTTPS domain for a deployed site. Keep PayMongo test mode disabled for the current offline-payment workflow.

## Testing

Use a separate fresh clone without real credentials, a disposable database, and no production storage links. Review `phpunit.xml` and any `.env.testing` overrides before running tests. On macOS/Linux:

```sh
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= MAIL_MAILER=array CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync GOOGLE_SHEETS_WEBHOOK_URL= GOOGLE_SHEETS_WEBHOOK_SECRET= PAYMONGO_TEST_MODE=false PAYMONGO_SECRET_KEY= PAYMONGO_WEBHOOK_SECRET= php artisan test
npm run build
php artisan view:cache
```

Run the JavaScript smoke tests under `tests/` with Node.js. The local Phase 5 QA run on December 9, 2026 reported 125 tests and 737 assertions, six JavaScript smoke tests, successful Vite build and Blade compilation. Live Google Sheets metadata and SMTP delivery were verified separately. A fresh GitHub clone and live booking synchronization still require separate verification; these results do not constitute a security certification.

## Security and data handling

Never commit `.env`, actual API credentials, database dumps, private customer records, reset tokens or runtime uploads. Keep `APP_DEBUG=false` and use HTTPS for production. Review tracked and historical content before publishing. Keep original licensed/authorized catalog assets needed for seeding; do not publish private customer images. The project is intended for academic evaluation; repository access and asset permissions should be confirmed by the owner.

## Project documentation

Technical documentation and AI disclosure are submitted separately according to the course guide. The repository link and actual last commit date belong in the final documentation.
