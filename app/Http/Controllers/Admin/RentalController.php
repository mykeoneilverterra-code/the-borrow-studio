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
        'pending' => ['cancelled'], // Offline requests must be verified via verifyRentalPayment().
        'reserved' => ['confirmed', 'cancelled'],
        'confirmed' => ['cancelled'],
        'picked_up' => ['late'],
        'ongoing' => ['late'],
        'late' => [],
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
        $rental->load(['dress', 'dressUnit']);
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
        ]);

        $updated = DB::transaction(function () use ($rental, $data, $request) {
            // Lock dress first, then rental, same ordering as checkout and webhook.
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $next = $data['status'];
            if (!in_array($next, self::TRANSITIONS[$locked->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => 'This status change is not permitted. Verify actual rental payment separately before confirmation.',
                ]);
            }
            // Confirming an old/legacy booking still requires verified payment.
            // Check again under the rental lock, not only in permission middleware.
            if ($next === 'confirmed' &&
                ($locked->payment_status !== 'paid' || !$locked->rental_paid_at)) {
                throw ValidationException::withMessages([
                    'status' => 'Payment must be verified before confirming this reservation.',
                ]);
            }
            // The Admin V3 fulfillment routes exclusively handle dispatch,
            // delivery and physical returns so records cannot be bypassed.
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

    /**
     * Record an independently verified offline rental-fee payment.
     * This never collects money. It is only for new manual requests; a legacy
     * PayMongo checkout cannot be converted using this admin action.
     */
    public function verifyRentalPayment(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $data = $request->validate([
            'payment_method' => ['nullable', Rule::in(['cash', 'gcash', 'bank_transfer'])],
            'payment_reference' => ['nullable', 'string', 'min:3', 'max:160'],
            'payment_amount' => ['required', 'numeric', 'min:0.01'],
            'confirmed_received' => ['required', 'accepted'],
        ]);
        // Legacy payment forms without a method still require a reference.
        // Only the explicit Cash option can use an internally generated receipt.
        $method = $data['payment_method'] ?? 'manual';
        $reference = trim((string) ($data['payment_reference'] ?? ''));
        if ($method !== 'cash' && $reference === '') {
            throw ValidationException::withMessages([
                'payment_reference' => 'A real transaction or receipt ID is required for non-cash payments.',
            ]);
        }
        $updated = DB::transaction(function () use ($request, $rental, $data, $method, $reference) {
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending' || $locked->payment_status !== 'unpaid' ||
                $locked->rental_paid_at || $locked->paymongo_checkout_id) {
                throw ValidationException::withMessages([
                    'payment_reference' => 'Only unpaid manual reservation requests can be verified here.',
                ]);
            }
            // Compare integer cent amounts to avoid floating point rounding errors.
            if ((int) round(((float) $data['payment_amount']) * 100) !==
                (int) round(((float) $locked->rental_total) * 100)) {
                throw ValidationException::withMessages([
                    'payment_amount' => 'Verified amount must equal the full rental fee of ₱'.number_format((float) $locked->rental_total, 2).'.',
                ]);
            }
            $receipt = $reference !== ''
                ? $reference
                : 'CASH-'.$locked->reference.'-'.$locked->id;
            $locked->forceFill([
                'payment_status' => 'paid',
                'rental_paid_at' => now(),
                'status' => 'reserved',
            ])->save();
            $this->audit($request, $locked, 'rental_fee_received_offline',
                'pending / unpaid', 'reserved / paid', $receipt,
                'Method: '.str_replace('_', ' ', $method).'. Actual rental payment verified by admin; no online charge.');
            return $locked;
        }, 3);
        return $this->syncAndBack($sheets, $updated);
    }

    public function verifyDeposit(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $data = $request->validate([
            'deposit_method' => ['nullable', Rule::in(['cash', 'gcash', 'bank_transfer'])],
            'deposit_reference' => ['nullable', 'string', 'min:3', 'max:160'],
            'confirmed_received' => ['required', 'accepted'],
        ]);
        $depositMethod = $data['deposit_method'] ?? 'manual';
        $depositReference = trim((string) ($data['deposit_reference'] ?? ''));
        if ($depositMethod !== 'cash' && $depositReference === '') {
            throw ValidationException::withMessages([
                'deposit_reference' => 'A real deposit transaction or receipt ID is required for non-cash payments.',
            ]);
        }
        $updated = DB::transaction(function () use ($rental, $data, $request, $depositMethod, $depositReference) {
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
            $receipt = $depositReference !== ''
                ? $depositReference
                : 'CASH-DEP-'.$locked->reference.'-'.$locked->id;
            $locked->forceFill([
                'deposit_status' => 'held',
                'deposit_received_at' => now(),
                'deposit_payment_reference' => $receipt,
            ])->save();
            $this->audit($request, $locked, 'deposit_received', 'not_collected', 'held', $receipt,
                'Method: '.str_replace('_', ' ', $depositMethod).'. Actual refundable deposit received.');
            return $locked;
        }, 3);
        return $this->syncAndBack($sheets, $updated);
    }

    public function refundDeposit(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $data = $request->validate([
            'refund_method' => ['nullable', Rule::in(['cash', 'gcash', 'bank_transfer'])],
            'refund_reference' => ['nullable', 'string', 'min:3', 'max:160'],
            'confirmed_refunded' => ['required', 'accepted'],
        ]);
        $refundMethod = $data['refund_method'] ?? 'manual';
        $refundReference = trim((string) ($data['refund_reference'] ?? ''));
        if ($refundMethod !== 'cash' && $refundReference === '') {
            throw ValidationException::withMessages([
                'refund_reference' => 'A real refund transaction or receipt ID is required for non-cash refunds.',
            ]);
        }
        $updated = DB::transaction(function () use ($rental, $data, $request, $refundMethod, $refundReference) {
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'returned' || $locked->deposit_status !== 'held') {
                throw ValidationException::withMessages([
                    'refund_reference' => 'Deposit can be recorded as fully refunded only after return and inspection.',
                ]);
            }
            $inspection = DB::table('borrow_fulfillments')
                ->where('rental_id', $locked->id)->first();
            $legacyInspection = !$inspection || !$inspection->returned_at || !$inspection->return_condition;
            if ($legacyInspection && (
                $request->user()->borrow_role !== 'owner' ||
                !$request->boolean('confirmed_legacy_inspection')
            )) {
                throw ValidationException::withMessages([
                    'confirmed_legacy_inspection' => 'A historical return has no inspection record. The owner must personally verify and acknowledge the actual return before refunding.',
                ]);
            }
            if (!$legacyInspection && $inspection->return_condition !== 'ready' &&
                !$request->boolean('confirmed_condition_reviewed')) {
                throw ValidationException::withMessages([
                    'confirmed_condition_reviewed' => 'Review the cleaning/repair condition and explicitly confirm the full refund.',
                ]);
            }
            $receipt = $refundReference !== ''
                ? $refundReference
                : 'CASH-REF-'.$locked->reference.'-'.$locked->id;
            $locked->forceFill([
                'deposit_status' => 'refunded',
                'deposit_refunded_at' => now(),
                'deposit_refund_reference' => $receipt,
            ])->save();
            $this->audit($request, $locked, 'deposit_refunded', 'held', 'refunded', $receipt,
                'Method: '.str_replace('_', ' ', $refundMethod).'. Actual deposit refund returned to customer. Inspection: '.($legacyInspection ? 'legacy return personally verified by owner' : $inspection->return_condition).'.');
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
        $target = request()->boolean('from_smart_booking') ? 'admin.rentals.review' : 'admin.rentals.show';
        return redirect()->route($target, $rental)->with(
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
