# The Borrow Studio — Phase 2: Secure Admin Login & Dashboard

**Purpose:** Add a protected Laravel administrator portal to the current `the-borrow` project (brand: The Borrow Studio) without changing the public luxury storefront, checkout flow, Google Sheets `Code.gs`, or 19 dress image files.

This package was built against the actual previously supplied `the-borrow-studio-paymongo-terms-and-deposit.zip` structure. It expects Laravel 13.x, `User`, `Dress`, `Rental`, `GoogleSheetsBookingSync`, existing PayMongo and spreadsheet integrations. If those files are missing or your project has been customized, **back up and compare before installing**.

## What's included

- **`/admin/login`** with CSRF, 5-attempt/minute login throttling, session regeneration, logout, and restricted admin access.
- Interactive CLI-only admin creation (`php artisan borrow:create-admin`); no public registration and no embedded password.
- **`/admin`** dashboard with counts from your real database (dresses, pending checkout, reserved dresses, active rentals, outstanding deposits).
- **`/admin/rentals`** search/filter bookings and **`/admin/rentals/{id}`** manage each reservation.
- Staff may update allowed booking statuses, record **actually received** security deposits, and record **actually refunded** security deposits. Each action creates an audit trail in MySQL.
- **Google Sheets Retry Sync** reuses `App\Services\GoogleSheetsBookingSync`, including P (rental payment) and Q (deposit status). No new `Code.gs` required if you installed the previous PayMongo-compatible script.
- Existing `/admin/dresses` inventory CRUD remains available, now behind authenticated admin middleware.
- New self-contained cream/beige/brown admin CSS in `public/css/the-borrow-admin.css`, isolated from public storefront styling.

## Before installation — must do

1. Back up your **full `the-borrow` project and MySQL database**. Make sure `php artisan migrate:status` works.
2. Use the latest prior PayMongo + rental terms upgrade; this add-on does **not** replace your BookingController, PayMongoWebhookController, `Rental` model, existing GoogleSheetsBookingSync, or `Code.gs`.
3. If PayMongo registration is still paused, keep checkout disabled for real customers and do **not** manually mark rentals Paid. The admin dashboard can still be created and tested with existing bookings.
4. Make sure `APP_DEBUG=false` if the site is reachable by anybody else. Use HTTPS before hosting publicly. Do not expose the admin portal on a public testing tunnel without proper protections.

## Installation (macOS + VS Code)

Open terminal inside your Laravel project folder `the-borrow`:

```bash
# Create backups of the existing project and database first.
# The ZIP is downloaded into ~/Downloads:
unzip -o "$HOME/Downloads/the-borrow-studio-phase2-admin.zip" -d .

# Safely remove ONLY the old LocalOnly admin block in routes/web.php
# and register the new protected routes. A dated backup is created.
php tools/install_borrow_phase2_routes.php

php artisan optimize:clear
php artisan migrate
php artisan route:list --path=admin -v

# Interactive; password is hidden and NEVER passed as a command argument.
php artisan borrow:create-admin

php artisan serve
```

Go to `http://127.0.0.1:8000/admin/login` and sign in. Your dashboard is `/admin`.

**No `migrate:fresh`, no seeding reset, and no overwriting `.env`.** Your public storefront and PayMongo webhook routes remain in `routes/web.php`.

### If the route installer stops safely

The installer only automatically edits `routes/web.php` if it finds the exact old local-only admin route group from our prior PayMongo upgrade:

```php
Route::middleware(LocalOnly::class)->prefix('admin')->name('admin.')->group(function () {
    Route::resource('dresses', AdminDressController::class)->except('show');
    Route::get('rentals', [AdminRentalController::class, 'index'])->name('rentals.index');
    Route::patch('rentals/{rental}', [AdminRentalController::class, 'update'])->name('rentals.update');
});
```

If your routes have changed, do **not** leave the old group active. Manually delete the entire old block and add exactly this **once** to the bottom of your `routes/web.php`:

```php
require __DIR__.'/admin.php';
```

Do not remove or protect `/webhooks/paymongo`; PayMongo still needs to send signed POST requests there.

## Important admin operation rules

- **Payment status is read-only** in the admin UI. The only supported way to change a PayMongo checkout into `paid` is a verified signed PayMongo webhook.
- A `pending_payment` or `payment_review` booking cannot be manually changed to `reserved`.
- To mark a dress `picked_up`, it must have an authenticated PayMongo rental payment plus a recorded verified deposit (`held`, with deposit receipt timestamp).
- To record deposit receipt: money must have arrived in the studio's actual account; enter its independent transaction/receipt reference and tick the confirmation box.
- To record refund: dress must have been marked returned and inspected, and the deposit must be held. The admin page only **records a real refund**; it does not automatically transfer money.
- Cancelling a fully paid booking does not automatically issue a refund; follow the current policy and applicable law.
- Existing old bookings may not have `rental_paid_at`, so the app deliberately blocks handover until payment history has been properly reconciled. Never fabricate payment timestamps.
- Each booking status / deposit change writes a financial audit record (admin ID, booking reference, before/after, timestamp and transaction reference).
- Sync actions update existing Google Sheets rows by booking reference. If the sync fails, MySQL remains the source of truth; retry within the admin page.

## Manual checks

1. Open `/admin` logged out → should redirect to `/admin/login`.
2. Enter a wrong password → login rejected.
3. Log in as the new admin → see dashboard counts from database.
4. Visit `/admin/rentals` and open an existing reference. Payment status should be read-only.
5. Check you cannot mark an unpaid rental `picked_up` or `reserved` through admin.
6. Retry Sheets sync on an existing booking → the spreadsheet should update the same reference, not create a new row.
7. Check dress inventory `/admin/dresses`, then log out; re-opening `/admin` should require login.

### Automated tests — TEST DATABASE ONLY

Before running `RefreshDatabase` feature tests, use **a separate dedicated SQLite/testing database**, not the MySQL database holding your actual business bookings:

```bash
php artisan test --filter=BorrowAdminAccessTest
```

## Troubleshooting

- `Command "borrow:create-admin" is not defined`: run `php artisan optimize:clear`, confirm file `app/Console/Commands/CreateBorrowAdmin.php` exists.
- `Route [admin.login] not defined`: the installer has not patched `routes/web.php` or you did not `php artisan optimize:clear`.
- Database column `is_admin` not found: run `php artisan migrate`.
- Google Sheets sync fails: verify previous existing `GOOGLE_SHEETS_WEBHOOK_URL`, `GOOGLE_SHEETS_WEBHOOK_SECRET`, Apps Script deployment; never reveal secrets.
- Blank admin styling: check `public/css/the-borrow-admin.css` exists and reload browser (Cmd+Shift+R).
- `view [admin.dresses.index] not found`: install the prior luxury storefront starter containing inventory templates; this add-on reuses them and does not overwrite them.

## Production notes

Not yet ready for real online payments. Beyond admin authentication, consider optional MFA, password reset using verified mail, hosted HTTPS, backups, monitoring, support workflow for refunds/chargebacks, and payment reconciliation. The test PayMongo integration still needs successful end-to-end verification with test account and webhook. A manual deposit receipt action must never be used as proof of payment unless independently verified.
