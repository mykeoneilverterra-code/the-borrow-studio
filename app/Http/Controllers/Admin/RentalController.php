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
