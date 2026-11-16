# The Borrow Studio — Phase 2 Complete Source Code

This document contains every PHP and CSS file in the Phase 2 package. See README.md for exact install and setup instructions.

## `app/Console/Commands/CreateBorrowAdmin.php`

```php
<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateBorrowAdmin extends Command
{
    protected $signature = 'borrow:create-admin';
    protected $description = 'Securely create a new The Borrow Studio administrator';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Administrator name'));
        $email = strtolower(trim((string) $this->ask('Administrator email')));
        $password = (string) $this->secret('Strong password (at least 12 characters)');
        $confirm = (string) $this->secret('Repeat password');

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) $this->error($error);
            return self::FAILURE;
        }
        if (!hash_equals($password, $confirm)) {
            $this->error('Passwords do not match.');
            return self::FAILURE;
        }

        $user = new User();
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => true,
        ]);
        $user->save();
        $this->info('Administrator account created. Go to /admin/login.');
        $this->warn('Do not publish this terminal history or share credentials.');
        return self::SUCCESS;
    }
}

```

## `app/Http/Controllers/Admin/AuthController.php`

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function show(Request $request)
    {
        if (Auth::guard('web')->check() && Auth::guard('web')->user()->is_admin) {
            return redirect()->route('admin.dashboard');
        }
        return response()->view('admin.auth.login', [], 200, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        // Never authenticate ordinary users into the administrator area.
        if (Auth::guard('web')->attempt([
            'email' => strtolower(trim($credentials['email'])),
            'password' => $credentials['password'],
            'is_admin' => 1,
        ], false)) {
            $request->session()->regenerate();
            return redirect()->intended(route('admin.dashboard'));
        }

        return back()->withErrors([
            'email' => 'Invalid administrator credentials.',
        ])->onlyInput('email');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('admin.login')->with('success', 'Signed out securely.');
    }
}

```

## `app/Http/Controllers/Admin/DashboardController.php`

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dress;
use App\Models\Rental;

class DashboardController extends Controller
{
    public function index()
    {
        $stats = [
            'dress_variants' => Dress::query()->count(),
            'active_dresses' => Dress::query()->where('is_active', true)->count(),
            'pending_payment' => Rental::query()->whereIn('status', ['pending_payment', 'payment_review'])->count(),
            'reserved' => Rental::query()->whereIn('status', ['reserved', 'confirmed'])->count(),
            'ongoing' => Rental::query()->whereIn('status', ['picked_up', 'ongoing', 'late'])->count(),
            'deposit_due' => Rental::query()->whereIn('status', ['reserved', 'confirmed'])
                ->where('payment_status', 'paid')->where('deposit_status', 'not_collected')->count(),
        ];

        $recent = Rental::with('dress')->latest()->limit(8)->get();
        return view('admin.dashboard', compact('stats', 'recent'));
    }
}

```

## `app/Http/Controllers/Admin/RentalController.php`

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dress;
use App\Models\Rental;
use App\Services\GoogleSheetsBookingSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RentalController extends Controller
{
    private const TRANSITIONS = [
        'pending' => ['cancelled'],
        'reserved' => ['confirmed', 'picked_up', 'cancelled'],
        'confirmed' => ['picked_up', 'cancelled'],
        'picked_up' => ['ongoing', 'returned', 'late'],
        'ongoing' => ['returned', 'late'],
        'late' => ['returned'],
        'returned' => [],
        'cancelled' => [],
        'pending_payment' => [],
        'payment_review' => [],
        'payment_expired' => [],
    ];

    public function index(Request $request)
    {
        $filter = $request->validate([
            'status' => ['nullable', Rule::in(Rental::STATUSES)],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $query = Rental::query()->with('dress')->latest();
        if (!empty($filter['status'])) $query->where('status', $filter['status']);
        if (!empty($filter['q'])) {
            $term = str_replace(['%', '_'], ['\\%', '\\_'], trim($filter['q']));
            $query->where(function ($q) use ($term) {
                $q->where('reference', 'like', '%'.$term.'%')
                    ->orWhere('customer_name', 'like', '%'.$term.'%');
            });
        }
        $rentals = $query->paginate(15)->withQueryString();
        return view('admin.rentals.index', compact('rentals', 'filter'));
    }

    public function show(Rental $rental)
    {
        $rental->load('dress');
        $allowed = self::TRANSITIONS[$rental->status] ?? [];
        $audit = DB::table('borrow_admin_audit_logs')
            ->where('rental_id', $rental->id)->latest()->limit(20)->get();
        return view('admin.rentals.show', compact('rental', 'allowed', 'audit'));
    }

    public function updateStatus(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Rental::STATUSES)],
            'note' => ['nullable', 'string', 'max:1000'],
            'inspected' => ['nullable', 'accepted'],
        ]);

        $updated = DB::transaction(function () use ($rental, $data, $request) {
            // Lock dress first, then rental, same ordering as checkout and webhook.
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $next = $data['status'];
            if (!in_array($next, self::TRANSITIONS[$locked->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => 'This status change is not permitted. PayMongo controls payment confirmation.',
                ]);
            }
            if (in_array($next, ['picked_up', 'ongoing'], true) &&
                ($locked->payment_status !== 'paid' || !$locked->rental_paid_at || $locked->deposit_status !== 'held' || !$locked->deposit_received_at)) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot release the dress until verified rental payment and security deposit are recorded.',
                ]);
            }
            if ($next === 'returned' && !$request->boolean('inspected')) {
                throw ValidationException::withMessages([
                    'inspected' => 'Confirm that the dress has physically returned and been inspected.',
                ]);
            }
            if ($next === 'cancelled' && strlen(trim((string) ($data['note'] ?? ''))) < 6) {
                throw ValidationException::withMessages([
                    'note' => 'A cancellation reason (at least 6 characters) is required.',
                ]);
            }
            $before = $locked->status;
            $locked->status = $next;
            $locked->save();
            $this->audit($request, $locked, 'booking_status', $before, $next, null, $data['note'] ?? null);
            return $locked;
        }, 3);
        return $this->syncAndBack($sheets, $updated);
    }

    public function verifyDeposit(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $data = $request->validate([
            'deposit_reference' => ['required', 'string', 'min:3', 'max:160'],
            'confirmed_received' => ['required', 'accepted'],
        ]);
        $updated = DB::transaction(function () use ($rental, $data, $request) {
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if ($locked->deposit_status !== 'not_collected' ||
                !in_array($locked->status, ['reserved', 'confirmed'], true) ||
                $locked->payment_status !== 'paid' || !$locked->rental_paid_at ||
                (float) $locked->security_deposit <= 0) {
                throw ValidationException::withMessages([
                    'deposit_reference' => 'Only verified paid and reserved bookings with an outstanding deposit can be marked Held.',
                ]);
            }
            $locked->forceFill([
                'deposit_status' => 'held',
                'deposit_received_at' => now(),
                'deposit_payment_reference' => trim($data['deposit_reference']),
            ])->save();
            $this->audit($request, $locked, 'deposit_received', 'not_collected', 'held', trim($data['deposit_reference']));
            return $locked;
        }, 3);
        return $this->syncAndBack($sheets, $updated);
    }

    public function refundDeposit(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $data = $request->validate([
            'refund_reference' => ['required', 'string', 'min:3', 'max:160'],
            'confirmed_refunded' => ['required', 'accepted'],
        ]);
        $updated = DB::transaction(function () use ($rental, $data, $request) {
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'returned' || $locked->deposit_status !== 'held') {
                throw ValidationException::withMessages([
                    'refund_reference' => 'Deposit can be recorded as fully refunded only after return and inspection.',
                ]);
            }
            $locked->forceFill([
                'deposit_status' => 'refunded',
                'deposit_refunded_at' => now(),
                'deposit_refund_reference' => trim($data['refund_reference']),
            ])->save();
            $this->audit($request, $locked, 'deposit_refunded', 'held', 'refunded', trim($data['refund_reference']));
            return $locked;
        }, 3);
        return $this->syncAndBack($sheets, $updated);
    }

    public function sync(Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        return $this->syncAndBack($sheets, $rental);
    }

    private function syncAndBack(GoogleSheetsBookingSync $sheets, Rental $rental)
    {
        $ok = $sheets->sync($rental->refresh()->load('dress'));
        return redirect()->route('admin.rentals.show', $rental)->with(
            $ok ? 'success' : 'warning',
            $ok ? 'Saved in MySQL and synchronized to Google Sheets.'
                : 'Saved in MySQL; Google Sheets did not confirm sync. Retry from this page.'
        );
    }

    private function audit(Request $request, Rental $rental, string $action, ?string $from,
                           ?string $to, ?string $reference = null, ?string $note = null): void
    {
        DB::table('borrow_admin_audit_logs')->insert([
            'admin_user_id' => $request->user()->id,
            'rental_id' => $rental->id,
            'booking_reference' => $rental->reference,
            'action' => $action,
            'before_value' => $from,
            'after_value' => $to,
            'external_reference' => $reference,
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

```

## `app/Http/Middleware/EnsureBorrowAdmin.php`

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureBorrowAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::guard('web')->check()) {
            return redirect()->guest(route('admin.login'));
        }

        if (!(bool) Auth::guard('web')->user()->is_admin) {
            abort(403, 'This area is for The Borrow Studio administrators only.');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        return $response;
    }
}

```

## `database/migrations/2026_11_03_000100_add_is_admin_to_users_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'is_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_admin')->default(false);
            });
        }
    }

    // Deliberately non-destructive; do not delete admin privilege history on rollback.
    public function down(): void {}
};

```

## `database/migrations/2026_11_03_000200_create_borrow_admin_audit_logs_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('borrow_admin_audit_logs')) {
            Schema::create('borrow_admin_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_user_id');
                $table->unsignedBigInteger('rental_id')->nullable();
                $table->string('booking_reference', 64)->nullable();
                $table->string('action', 80);
                $table->string('before_value', 120)->nullable();
                $table->string('after_value', 120)->nullable();
                $table->string('external_reference', 160)->nullable();
                $table->text('note')->nullable();
                $table->timestamps();
                $table->index(['rental_id', 'created_at']);
            });
        }
    }

    // Financial audit logs must not be removed by an ordinary rollback.
    public function down(): void {}
};

```

## `database/migrations/2026_11_03_000300_add_borrow_deposit_audit_fields_to_rentals.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach ([
            'deposit_received_at' => 'timestamp',
            'deposit_refunded_at' => 'timestamp',
            'deposit_payment_reference' => 'string',
            'deposit_refund_reference' => 'string',
        ] as $column => $type) {
            if (!Schema::hasColumn('rentals', $column)) {
                Schema::table('rentals', function (Blueprint $table) use ($column, $type) {
                    if ($type === 'timestamp') {
                        $table->timestamp($column)->nullable();
                    } else {
                        $table->string($column, 160)->nullable();
                    }
                });
            }
        }
    }

    public function down(): void {}
};

```

## `public/css/the-borrow-admin.css`

```css
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Italiana&display=swap');
:root{--bg:#f7f3ef;--panel:#fffdfa;--ink:#342923;--muted:#8d8177;--line:#e8dfd6;--brown:#4b372f;--light:#eee5dd;--sand:#ba9c8a;--shadow:0 10px 28px rgba(66,46,34,.035)}
*{box-sizing:border-box}body{margin:0;color:var(--ink);font-family:'DM Sans',system-ui,-apple-system,sans-serif;font-size:14px;background:var(--bg)}a{color:inherit;text-decoration:none}button,input,select,textarea{font:inherit}button{cursor:pointer}button:disabled{cursor:not-allowed;opacity:.5}h1,h2,h3,p{margin-top:0}em{font-style:italic;color:#aa8471}h1,h2,.admin-brand,.login-mark{font-family:'Italiana',Georgia,serif;font-weight:400}h1{font-size:clamp(36px,4vw,57px);line-height:1.1;margin:9px 0 13px}h2{font-size:30px;line-height:1.15;margin:12px 0 20px}.muted{color:var(--muted);line-height:1.7}.small{font-size:12px}.eyebrow,.mini-label,.side-caption,.topbar,.field,.filter-bar label{letter-spacing:.18em;font-size:10px;font-weight:700}.admin-shell{display:flex;min-height:100vh}.admin-sidebar{width:254px;flex:0 0 254px;padding:33px 23px;border-right:1px solid var(--line);background:#f2ebe5;display:flex;flex-direction:column;position:sticky;top:0;height:100vh}.admin-brand{font-size:29px;line-height:1.02;display:block;margin:5px 0 75px}.admin-brand em{display:block}.admin-brand small{display:block;font-family:'DM Sans',sans-serif;font-size:9px;letter-spacing:.28em;margin-top:15px;color:var(--muted);font-style:normal}.side-caption{color:#a99586;margin:0 0 16px 10px}.admin-sidebar nav{display:flex;flex-direction:column;gap:8px}.admin-sidebar nav a{padding:13px 15px;font-size:12px;color:#7b665a;transition:.15s}.admin-sidebar nav a:hover,.admin-sidebar nav a.active{background:#fffaf5;color:#4b372f;border-radius:5px}.sidebar-bottom{margin-top:auto;border-top:1px solid #decfc3;padding-top:22px}.admin-user{display:flex;align-items:center;gap:10px;margin-bottom:17px}.user-avatar{width:34px;height:34px;border:1px solid #c9b6a7;border-radius:50%;display:grid;place-items:center;font-family:Georgia,serif;font-size:16px}.admin-user strong,.admin-user small{display:block}.admin-user strong{font-size:12px}.admin-user small{font-size:10px;color:var(--muted);margin-top:3px}.sign-out{border:0;background:none;padding:0;color:#735a4d;text-decoration:underline;text-underline-offset:4px;font-size:11px}.admin-main{flex:1;min-width:0;padding:0 clamp(20px,4vw,58px) 24px}.admin-topbar{padding:23px 0;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;gap:12px;color:#947f73}.topbar-divider{padding:0 12px;color:#cdbbb0}.topbar-right{color:#b2a59a}.admin-heading{margin:41px 0 33px;display:flex;justify-content:space-between;align-items:center;gap:20px}.admin-heading .muted{font-size:13px}.accent-dot{color:var(--sand)}.button-primary,.button-outline{display:inline-flex;align-items:center;justify-content:center;gap:12px;padding:15px 21px;border:1px solid var(--brown);font-size:10px;letter-spacing:.12em;font-weight:700;min-height:45px;white-space:nowrap}.button-primary{background:var(--brown);color:white}.button-outline{background:transparent;color:var(--brown)}.button-primary:hover{background:#35251f}.button-outline:hover{background:var(--light)}.button-primary.full,.button-outline.full{width:100%}.stats-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px;margin-bottom:40px}.stat-card{background:var(--panel);border:1px solid var(--line);min-height:178px;padding:25px 27px;box-shadow:var(--shadow);display:flex;flex-direction:column}.stat-card h2{font-size:49px;margin:auto 0 7px}.stat-card p{font-size:10px;letter-spacing:.12em;font-weight:700;color:#928072;margin:0}.stat-index{font-size:10px;color:#b49d8e}.section-bar{display:flex;justify-content:space-between;align-items:flex-end;gap:15px;margin:34px 0 13px}.section-bar h2{margin:6px 0 0}.text-link{font-size:10px;letter-spacing:.1em;text-decoration:underline;text-underline-offset:4px;font-weight:700;white-space:nowrap}.admin-table-wrap{width:100%;overflow:auto;border:1px solid var(--line);background:var(--panel)}.admin-table{width:100%;border-collapse:collapse;min-width:750px}.admin-table th{text-align:left;background:#f4ede6;color:#8d786a;font-size:9px;letter-spacing:.13em;padding:17px 15px;white-space:nowrap}.admin-table td{padding:16px 15px;border-top:1px solid var(--line);font-size:12px;vertical-align:top;line-height:1.6}.admin-table td small{color:var(--muted)}.admin-table tr:hover td{background:#fffcf9}.status-tag{display:inline-block;padding:6px 9px;border:1px solid #dfd3c8;color:#735d4f;background:#f9f3ed;border-radius:3px;font-size:10px;line-height:1.25;text-transform:capitalize;white-space:nowrap}.empty-state{text-align:center;padding:45px 15px!important;color:var(--muted)}.helper-note{font-size:12px;color:var(--muted);line-height:1.75;margin:18px 0}.admin-pager{margin-top:20px}.flash{margin:20px 0 0;padding:15px 17px;border:1px solid var(--line);font-size:12px}.flash.success{background:#f0f7ef;border-color:#cde0c6;color:#31583e}.flash.warning{background:#fff7e5;border-color:#e8d4ac;color:#785422}.flash.error,.form-errors{background:#fff0ee;border:1px solid #dfb1aa;color:#90352b;padding:15px 17px;margin:15px 0}.flash ul,.form-errors ul{margin:6px 0;padding-left:18px}.admin-footer{margin-top:60px;border-top:1px solid var(--line);color:#b09f92;padding-top:22px;font-size:11px}.filter-bar{display:flex;gap:10px;align-items:end;background:#fffdfb;border:1px solid var(--line);padding:18px;margin:22px 0}.filter-bar label{flex:1;min-width:150px}.filter-bar input,.filter-bar select,.field input,.field select,.field textarea,.admin-form input,.admin-form select,.admin-form textarea{display:block;width:100%;border:1px solid #e2d7ce;background:white;padding:12px 12px;color:var(--ink);margin-top:9px;border-radius:2px;outline:none;letter-spacing:normal;font-size:13px;font-weight:400}.filter-bar input:focus,.field input:focus,.field textarea:focus,.field select:focus{border-color:#af8e7b}.field{display:block;margin:18px 0 20px;color:#755e52}.field textarea{resize:vertical;line-height:1.5}.checkline{display:flex;gap:9px;align-items:flex-start;line-height:1.55;font-size:12px;color:#766356;margin:15px 0 23px}.checkline input{margin-top:3px;accent-color:#675045}.detail-grid,.management-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:16px 0}.detail-card,.manage-card{background:var(--panel);border:1px solid var(--line);padding:27px 29px}.detail-list{display:grid;grid-template-columns:140px 1fr;row-gap:13px;column-gap:20px;font-size:12px;line-height:1.7}.detail-list dt{color:#9b887b}.detail-list dd{margin:0;overflow-wrap:anywhere}.sync-toolbar{display:flex;justify-content:space-between;align-items:center;gap:25px;padding:22px 25px;border:1px solid var(--line);background:#f1e8df;margin:22px 0}.sync-toolbar p{margin:4px 0 0}.admin-back{display:inline-block;color:#9a8477;letter-spacing:.13em;font-size:10px;margin-bottom:8px}.admin-form{background:var(--panel);border:1px solid var(--line);max-width:950px;padding:27px}.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}.admin-actions{display:flex;gap:10px}.admin-actions button{background:none;border:0;color:#73594e;text-decoration:underline;font-size:11px}.admin-form .button-primary{margin-top:16px}.login-screen{min-height:100vh;display:grid;grid-template-columns:minmax(350px,47%) 1fr;background:#f9f5f1}.login-panel{max-width:460px;width:calc(100% - 60px);margin:auto;min-height:600px;display:flex;flex-direction:column;justify-content:center;padding:35px 0}.login-mark{font-size:37px;letter-spacing:-.08em;margin-bottom:60px}.login-mark span{font-family:Georgia,serif;color:#b0907c;font-size:20px;vertical-align:top;margin-left:5px}.login-panel h1{font-size:clamp(52px,6vw,84px);margin:3px 0 14px}.login-panel .muted{max-width:350px;margin-bottom:24px}.login-panel form{margin-top:12px}.login-panel .login-footnote{font-size:11px;color:#a39184;line-height:1.7;margin:25px 0 0}.login-home{margin-top:28px;font-size:11px;text-decoration:underline;text-underline-offset:4px;color:#735e54}.login-art{background:linear-gradient(155deg,#d4baa7,#9c7b69);display:flex;align-items:center;justify-content:center;padding:45px;overflow:hidden}.art-inner{position:relative;border:1px solid rgba(255,255,255,.5);width:100%;max-width:630px;min-height:630px;padding:60px;display:flex;flex-direction:column;justify-content:space-between;color:white;isolation:isolate}.art-inner>span,.art-inner>p{font-size:10px;letter-spacing:.25em;position:relative;z-index:2}.art-inner h2{font-size:clamp(38px,5vw,70px);position:relative;z-index:2;line-height:1.2}.art-inner h2 em{color:#ffeadc}.art-ring{position:absolute;border:1px solid rgba(255,255,255,.45);border-radius:50% 50% 4% 4%;height:460px;width:320px;bottom:75px;right:-70px;transform:rotate(-18deg);z-index:1}.login-footnote{max-width:420px}@media(max-width:1100px){.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.detail-grid,.management-grid{grid-template-columns:1fr}.admin-sidebar{width:210px;flex-basis:210px}}@media(max-width:780px){.admin-shell{display:block}.admin-sidebar{position:static;width:100%;height:auto;flex-basis:auto;padding:17px 20px}.admin-brand{font-size:23px;margin:0 0 14px}.admin-brand em{display:inline}.admin-brand small{margin-top:5px}.admin-sidebar nav{flex-direction:row;overflow:auto}.admin-sidebar nav a{white-space:nowrap;padding:9px 12px}.side-caption,.sidebar-bottom{display:none}.admin-main{padding:0 19px 23px}.topbar-right{display:none}.admin-heading{align-items:flex-start;flex-direction:column;margin:30px 0}.filter-bar{flex-wrap:wrap}.login-screen{display:block}.login-panel{min-height:100vh}.login-art{display:none}}@media(max-width:520px){.stats-grid{grid-template-columns:1fr 1fr;gap:9px}.stat-card{padding:17px;min-height:142px}.stat-card h2{font-size:40px}.stat-card p{font-size:9px}.detail-list{grid-template-columns:1fr;row-gap:3px}.detail-list dd{margin-bottom:12px}.admin-heading h1{font-size:42px}.sync-toolbar{flex-direction:column;align-items:stretch}.field-grid{grid-template-columns:1fr}}

```

## `resources/views/admin/auth/login.blade.php`

```php
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Admin Sign In · The Borrow Studio</title><link rel="stylesheet" href="{{ asset('css/the-borrow-admin.css') }}"></head>
<body class="login-screen">
  <div class="login-panel">
    <div class="login-mark">TBS <span>✳</span></div>
    <p class="eyebrow">PRIVATE STUDIO ACCESS</p>
    <h1>Welcome <em>back.</em></h1>
    <p class="muted">Sign in to manage reservations, payments, and your dress collection.</p>
    @if(session('success'))<div class="flash success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="flash error" role="alert">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('admin.authenticate') }}">@csrf
      <label class="field">EMAIL ADDRESS<input type="email" name="email" required autofocus autocomplete="username" value="{{ old('email') }}" placeholder="admin@example.com"></label>
      <label class="field">PASSWORD<input type="password" name="password" required autocomplete="current-password" placeholder="Enter your password"></label>
      <button type="submit" class="button-primary full">SIGN IN TO DASHBOARD <span>↗</span></button>
    </form>
    <p class="login-footnote">Administrator accounts are created privately from the Laravel terminal. There is no public registration.</p>
    <a class="login-home" href="{{ route('home') }}">← Back to The Borrow Studio</a>
  </div>
  <div class="login-art" aria-hidden="true"><div class="art-inner"><span>THE BORROW STUDIO</span><h2>Beautiful pieces.<br><em>Thoughtful care.</em></h2><div class="art-ring"></div><p>CURATED OCCASIONWEAR RENTALS</p></div></div>
</body></html>

```

## `resources/views/admin/dashboard.blade.php`

```php
@extends('layouts.admin')
@section('title','Dashboard')
@section('section_label','DASHBOARD')
@section('content')
<div class="admin-heading">
  <div><span class="mini-label">STUDIO AT A GLANCE</span><h1>Good morning, <em>{{ explode(' ', trim(auth()->user()->name))[0] }}</em>.</h1><p class="muted">Your rental business, organized in one place.</p></div>
  <a class="button-primary" href="{{ route('admin.rentals.index') }}">MANAGE BOOKINGS ↗</a>
</div>
<div class="stats-grid">
  @foreach([
    ['DRESS VARIANTS', $stats['dress_variants'], '01'],
    ['AWAITING PAYMENT / REVIEW', $stats['pending_payment'], '02'],
    ['RESERVED DRESSES', $stats['reserved'], '03'],
    ['DEPOSITS NOT COLLECTED', $stats['deposit_due'], '04'],
    ['ACTIVE RENTALS', $stats['ongoing'], '05'],
    ['VISIBLE DRESSES', $stats['active_dresses'], '06'],
  ] as $item)
  <article class="stat-card"><span class="stat-index">{{ $item[2] }}</span><h2>{{ $item[1] }}</h2><p>{{ $item[0] }}</p></article>
  @endforeach
</div>
<div class="section-bar"><div><span class="mini-label">LATEST ACTIVITY</span><h2>Recent reservations</h2></div><a class="text-link" href="{{ route('admin.rentals.index') }}">VIEW ALL ↗</a></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>REFERENCE</th><th>CUSTOMER</th><th>DRESS</th><th>PICKUP</th><th>STATUS</th><th>DEPOSIT</th><th></th></tr></thead><tbody>
@forelse($recent as $rental)
<tr><td><a href="{{ route('admin.rentals.show',$rental) }}"><strong>{{ $rental->reference }}</strong></a></td><td>{{ $rental->customer_name }}</td><td>{{ $rental->dress?->name ?? '—' }}</td><td>{{ $rental->start_date?->format('M d, Y') ?? '—' }}</td><td><span class="status-tag">{{ str_replace('_',' ',ucwords($rental->status,'_')) }}</span></td><td>{{ str_replace('_',' ',ucwords($rental->deposit_status ?? 'unknown','_')) }}</td><td><a class="text-link" href="{{ route('admin.rentals.show',$rental) }}">VIEW ↗</a></td></tr>
@empty<tr><td colspan="7" class="empty-state">No bookings found yet.</td></tr>@endforelse
</tbody></table></div>
<p class="helper-note">Payment status is controlled by verified PayMongo events. The dashboard never treats a new booking as paid merely because the customer submitted a form.</p>
@endsection

```

## `resources/views/admin/rentals/index.blade.php`

```php
@extends('layouts.admin')
@section('title','Reservations')
@section('section_label','RESERVATIONS')
@section('content')
<div class="admin-heading"><div><span class="mini-label">BOOKING MANAGEMENT</span><h1>Reservations<span class="accent-dot">.</span></h1><p class="muted">View the payment and return lifecycle of every dress.</p></div></div>
<form class="filter-bar" method="GET" action="{{ route('admin.rentals.index') }}">
  <label>SEARCH REFERENCE OR CUSTOMER<input type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Reference or name"></label>
  <label>BOOKING STATUS<select name="status"><option value="">All statuses</option>@foreach(\App\Models\Rental::STATUSES as $st)<option value="{{ $st }}" @selected(($filter['status'] ?? '')===$st)>{{ ucwords(str_replace('_',' ',$st)) }}</option>@endforeach</select></label>
  <button class="button-primary" type="submit">FILTER ↗</button>
  <a class="text-link" href="{{ route('admin.rentals.index') }}">RESET</a>
</form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>REFERENCE</th><th>CUSTOMER</th><th>DRESS</th><th>DATES</th><th>RENTAL FEE</th><th>STATUS</th><th>PAYMENT</th><th>DEPOSIT</th><th>ACTION</th></tr></thead><tbody>
@forelse($rentals as $rental)
<tr>
  <td><strong>{{ $rental->reference }}</strong></td><td>{{ $rental->customer_name }}</td><td>{{ $rental->dress?->name ?? 'Missing dress' }}<br><small>{{ $rental->dress?->size }} · {{ $rental->dress?->color }}</small></td>
  <td>{{ $rental->start_date?->format('M d, Y') }}<br><small>to {{ $rental->return_date?->format('M d, Y') }}</small></td>
  <td>₱{{ number_format((float)$rental->rental_total,2) }}</td>
  <td><span class="status-tag">{{ ucwords(str_replace('_',' ',$rental->status)) }}</span></td>
  <td>{{ ucwords($rental->payment_status ?? 'Unknown') }}</td>
  <td>{{ ucwords(str_replace('_',' ',$rental->deposit_status ?? 'unknown')) }}</td>
  <td><a class="text-link" href="{{ route('admin.rentals.show',$rental) }}">MANAGE ↗</a></td>
</tr>
@empty<tr><td colspan="9" class="empty-state">No matching reservations.</td></tr>@endforelse
</tbody></table></div>
<div class="admin-pager">{{ $rentals->links() }}</div>
@endsection

```

## `resources/views/admin/rentals/show.blade.php`

```php
@extends('layouts.admin')
@section('title','Booking '.$rental->reference)
@section('section_label','BOOKING DETAILS')
@section('content')
<div class="admin-heading"><div><a class="admin-back" href="{{ route('admin.rentals.index') }}">← ALL RESERVATIONS</a><h1>{{ $rental->reference }}</h1><p class="muted">Saved in MySQL · Google Sheets can be retried below.</p></div><span class="status-tag">{{ strtoupper(str_replace('_',' ',$rental->status)) }}</span></div>
<div class="detail-grid">
  <section class="detail-card"><span class="mini-label">RESERVATION DETAILS</span><h2>Customer & dress</h2>
    <dl class="detail-list">
      <dt>Dress</dt><dd>{{ $rental->dress?->name ?? 'Missing dress' }} · {{ $rental->dress?->size }} / {{ $rental->dress?->color }}</dd>
      <dt>Customer</dt><dd>{{ $rental->customer_name }}</dd>
      <dt>Phone</dt><dd>{{ $rental->phone ?? '—' }}</dd>
      <dt>GCash number</dt><dd>{{ $rental->gcash_number ?? '—' }}</dd>
      <dt>Delivery location</dt><dd>{{ $rental->delivery_address ?: 'Not on file' }}</dd>
      <dt>Pick-up</dt><dd>{{ $rental->start_date?->format('M d, Y') }}</dd>
      <dt>Return</dt><dd>{{ $rental->return_date?->format('M d, Y') }}</dd>
      <dt>PayMongo checkout</dt><dd>{{ $rental->paymongo_checkout_id ?: 'Not created / legacy booking' }}</dd>
    </dl>
  </section>
  <section class="detail-card"><span class="mini-label">PAYMENT OVERVIEW</span><h2>Payment & security</h2>
    <dl class="detail-list">
      <dt>Rental fee</dt><dd>₱{{ number_format((float)$rental->rental_total,2) }}</dd>
      <dt>Refundable deposit due</dt><dd>₱{{ number_format((float)$rental->security_deposit,2) }}</dd>
      <dt>Total over both payments</dt><dd><strong>₱{{ number_format((float)$rental->rental_total + (float)$rental->security_deposit,2) }}</strong></dd>
      <dt>Rental payment</dt><dd><span class="status-tag">{{ $rental->payment_status ?? 'Unknown' }}</span></dd>
      <dt>Rental payment verified</dt><dd>{{ $rental->rental_paid_at?->format('M d, Y g:i A') ?? 'Not verified' }}</dd>
      <dt>Security deposit</dt><dd><span class="status-tag">{{ ucwords(str_replace('_',' ',$rental->deposit_status ?? 'unknown')) }}</span></dd>
      <dt>Deposit received</dt><dd>{{ $rental->deposit_received_at ? \Illuminate\Support\Carbon::parse($rental->deposit_received_at)->format('M d, Y g:i A') : 'Not recorded' }}</dd>
      <dt>Deposit refunded</dt><dd>{{ $rental->deposit_refunded_at ? \Illuminate\Support\Carbon::parse($rental->deposit_refunded_at)->format('M d, Y g:i A') : 'Not recorded' }}</dd>
    </dl>
  </section>
</div>
<div class="management-grid">
  <section class="manage-card"><span class="mini-label">MANAGE BOOKING</span><h2>Change rental status</h2>
    <p class="muted small">Only safe transitions are available. Payments cannot be manually marked Paid.</p>
    @if(count($allowed))
    <form method="POST" action="{{ route('admin.rentals.status', $rental) }}">@csrf @method('PATCH')
      <label class="field">NEXT STATUS<select name="status" required><option value="">Select next status</option>@foreach($allowed as $st)<option value="{{ $st }}">{{ ucwords(str_replace('_',' ',$st)) }}</option>@endforeach</select></label>
      <label class="field">NOTE / CANCELLATION REASON<textarea name="note" rows="3" maxlength="1000" placeholder="Required when cancelling">{{ old('note') }}</textarea></label>
      <label class="checkline"><input type="checkbox" name="inspected" value="1"> I have inspected the returned dress (required for Returned)</label>
      <button type="submit" class="button-primary full">SAVE BOOKING STATUS ↗</button>
    </form>
    @else<p class="helper-note">No manual status changes are permitted at this stage. Payment confirmation must come from PayMongo.</p>@endif
  </section>
  <section class="manage-card"><span class="mini-label">SECURITY DEPOSIT</span><h2>Receipt & refund</h2>
    <p class="muted small">₱{{ number_format((float)$rental->security_deposit,2) }} is separate from the online rental payment. Never record a deposit before the funds actually arrive.</p>
    @if($rental->deposit_status==='not_collected' && in_array($rental->status,['reserved','confirmed']) && $rental->payment_status==='paid' && $rental->rental_paid_at)
      <form method="POST" action="{{ route('admin.rentals.deposit.verify',$rental) }}">@csrf
        <label class="field">DEPOSIT TRANSACTION / RECEIPT REFERENCE<input name="deposit_reference" required maxlength="160" placeholder="Transaction ID or studio receipt number"></label>
        <label class="checkline"><input type="checkbox" name="confirmed_received" value="1" required> I have independently verified receipt of the full deposit.</label>
        <button type="submit" class="button-primary full">MARK DEPOSIT RECEIVED ↗</button>
      </form>
    @elseif($rental->status==='returned' && $rental->deposit_status==='held')
      <form method="POST" action="{{ route('admin.rentals.deposit.refund',$rental) }}">@csrf
        <label class="field">REFUND TRANSACTION REFERENCE<input name="refund_reference" required maxlength="160" placeholder="Refund transfer or cash receipt reference"></label>
        <label class="checkline"><input type="checkbox" name="confirmed_refunded" value="1" required> I have actually returned the full deposit to the customer.</label>
        <button type="submit" class="button-primary full">RECORD FULL REFUND ↗</button>
      </form>
    @else<p class="helper-note">Deposit action is unavailable for the current booking stage. This page records verified offline deposit events; it does not collect or send funds.</p>@endif
  </section>
</div>
<div class="sync-toolbar"><div><strong>Google Sheets synchronization</strong><p class="muted small">Re-sends the current MySQL record to the matching monthly tab and booking reference.</p></div><form method="POST" action="{{ route('admin.rentals.sync',$rental) }}">@csrf<button type="submit" class="button-outline">RETRY SHEETS SYNC ↗</button></form></div>
<div class="section-bar"><div><span class="mini-label">ACCOUNTABILITY</span><h2>Admin activity</h2></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>DATE / TIME</th><th>ACTION</th><th>BEFORE</th><th>AFTER</th><th>TRANSACTION REF</th></tr></thead><tbody>
@forelse($audit as $entry)<tr><td>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('M d, Y · g:i A') }}</td><td>{{ str_replace('_',' ',$entry->action) }}</td><td>{{ $entry->before_value ?? '—' }}</td><td>{{ $entry->after_value ?? '—' }}</td><td>{{ $entry->external_reference ?? '—' }}</td></tr>
@empty<tr><td colspan="5" class="empty-state">No admin changes recorded for this booking yet.</td></tr>@endforelse
</tbody></table></div>
@endsection

```

## `resources/views/layouts/admin.blade.php`

```php
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>@yield('title', 'Admin') · The Borrow Studio</title>
  <link rel="stylesheet" href="{{ asset('css/the-borrow-admin.css') }}">
</head>
<body class="tbs-admin-body">
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <a class="admin-brand" href="{{ route('admin.dashboard') }}">The Borrow <em>Studio.</em><small>MANAGEMENT CONSOLE</small></a>
      <p class="side-caption">YOUR WORKSPACE</p>
      <nav aria-label="Administration navigation">
        <a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">◫ &nbsp; Overview</a>
        <a class="{{ request()->routeIs('admin.rentals.*') ? 'active' : '' }}" href="{{ route('admin.rentals.index') }}">▤ &nbsp; Reservations</a>
        <a class="{{ request()->routeIs('admin.dresses.*') ? 'active' : '' }}" href="{{ route('admin.dresses.index') }}">♧ &nbsp; Dress inventory</a>
        <a href="{{ route('home') }}" target="_blank" rel="noopener">↗ &nbsp; Storefront</a>
      </nav>
      <div class="sidebar-bottom">
        <div class="admin-user"><span class="user-avatar">{{ strtoupper(substr(auth()->user()->name ?? 'A', 0, 1)) }}</span><span><strong>{{ auth()->user()->name }}</strong><small>Administrator</small></span></div>
        <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="sign-out" type="submit">Sign out ↗</button></form>
      </div>
    </aside>
    <main class="admin-main">
      <div class="admin-topbar"><span>THE BORROW STUDIO <span class="topbar-divider">/</span> @yield('section_label', 'OVERVIEW')</span><span class="topbar-right">LOCAL MANAGEMENT PORTAL</span></div>
      @if(session('success'))<div class="flash success" role="status">{{ session('success') }}</div>@endif
      @if(session('warning'))<div class="flash warning" role="status">{{ session('warning') }}</div>@endif
      @if(session('error'))<div class="flash error" role="alert">{{ session('error') }}</div>@endif
      @if($errors->any())<div class="flash error" role="alert"><strong>Please check:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
      @yield('content')
      <footer class="admin-footer">The Borrow Studio © {{ date('Y') }} · Private management dashboard</footer>
    </main>
  </div>
</body>
</html>

```

## `routes/admin.php`

```php
<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DressController;
use App\Http\Controllers\Admin\RentalController;
use App\Http\Middleware\EnsureBorrowAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')->name('authenticate');

    Route::middleware(EnsureBorrowAdmin::class)->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard', [DashboardController::class, 'index']);

        // Existing inventory controller and views, now protected by admin auth.
        Route::resource('dresses', DressController::class)->except('show');

        Route::get('/rentals', [RentalController::class, 'index'])->name('rentals.index');
        Route::get('/rentals/{rental}', [RentalController::class, 'show'])->name('rentals.show');
        Route::patch('/rentals/{rental}/status', [RentalController::class, 'updateStatus'])
            ->name('rentals.status');
        Route::post('/rentals/{rental}/deposit/verify', [RentalController::class, 'verifyDeposit'])
            ->name('rentals.deposit.verify');
        Route::post('/rentals/{rental}/deposit/refund', [RentalController::class, 'refundDeposit'])
            ->name('rentals.deposit.refund');
        Route::post('/rentals/{rental}/sync', [RentalController::class, 'sync'])
            ->middleware('throttle:10,1')->name('rentals.sync');
    });
});

```

## `tests/Feature/BorrowAdminAccessTest.php`

```php
<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/rentals')->assertRedirect('/admin/login');
        $this->get('/admin/dresses')->assertRedirect('/admin/login');
    }

    public function test_regular_user_cannot_access_admin(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => false])->save();
        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_admin_can_open_dashboard_and_reservations(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true])->save();
        $this->actingAs($user)->get('/admin')->assertOk();
        $this->actingAs($user)->get('/admin/rentals')->assertOk();
    }

    public function test_non_admin_credentials_are_not_accepted_by_admin_login(): void
    {
        $user = User::factory()->create(['password' => bcrypt('OrdinaryUserPassword123!')]);
        $user->forceFill(['is_admin' => false])->save();
        $this->post('/admin/login', [
            'email' => $user->email,
            'password' => 'OrdinaryUserPassword123!',
        ])->assertSessionHasErrors('email');
    }
}

```

## `tools/install_borrow_phase2_routes.php`

```php
<?php
/**
 * Safely replaces previous LocalOnly admin route group in existing routes/web.php.
 * Leaves storefront, booking, PayMongo webhook, and other routes unchanged.
 */
$root = dirname(__DIR__);
$file = $root.'/routes/web.php';
if (!is_file($file) || !is_file($root.'/routes/admin.php')) {
    fwrite(STDERR, "Missing routes/web.php or routes/admin.php. Run from Laravel root.\n");
    exit(1);
}
$code = file_get_contents($file);
if (str_contains($code, "require __DIR__.'/admin.php';")) {
    echo "Admin routes already registered; no change.\n";
    exit(0);
}
$pattern = "~Route::middleware\\(LocalOnly::class\\)->prefix\\('admin'\\)->name\\('admin\\.'\\)->group\\(function\\s*\\(\\)\\s*\\{.*?\\n\\}\\);~s";
$new = preg_replace($pattern, '', $code, -1, $count);
if ($count !== 1) {
    fwrite(STDERR, "Safe installer stopped: expected the previous LocalOnly admin route group. No files changed.\n");
    fwrite(STDERR, "Manually remove that group in routes/web.php and add: require __DIR__.'/admin.php';\n");
    exit(1);
}
$backup = $file.'.before-borrow-phase2-'.date('Ymd-His').'.bak';
if (!copy($file, $backup)) {
    fwrite(STDERR, "Could not create routes backup. No files changed.\n");
    exit(1);
}
$new = rtrim($new)."\n\n// All administrator routes are session-authenticated.\nrequire __DIR__.'/admin.php';\n";
if (file_put_contents($file, $new, LOCK_EX) === false) {
    fwrite(STDERR, "Failed to write routes/web.php. Backup: $backup\n");
    exit(1);
}
echo "Admin routes registered and old local-only group removed.\n";
echo "Backup: $backup\n";

```
