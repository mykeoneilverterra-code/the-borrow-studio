<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dress;
use App\Models\Rental;
use App\Services\GoogleSheetsBookingSync;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Guided offline-booking desk. The existing RentalController remains the
 * authority for money, status transitions, audit, and Google Sheets sync.
 */
class SmartBookingController extends Controller
{
    private const REVIEW_ACTION = 'offline_request_review_approved';

    private function pendingOffline(): Builder
    {
        return Rental::query()->where('status', 'pending')->where('payment_status', 'unpaid')
            ->whereNull('rental_paid_at')->whereNull('paymongo_checkout_id');
    }

    private function approved(Builder $query): Builder
    {
        return $query->whereExists(function ($q) {
            $q->selectRaw('1')->from('borrow_admin_audit_logs')
                ->whereColumn('borrow_admin_audit_logs.rental_id', 'rentals.id')
                ->where('borrow_admin_audit_logs.action', self::REVIEW_ACTION);
        });
    }

    private function unreviewed(Builder $query): Builder
    {
        return $query->whereNotExists(function ($q) {
            $q->selectRaw('1')->from('borrow_admin_audit_logs')
                ->whereColumn('borrow_admin_audit_logs.rental_id', 'rentals.id')
                ->where('borrow_admin_audit_logs.action', self::REVIEW_ACTION);
        });
    }

    public function index(Request $request)
    {
        $data = $request->validate([
            'queue' => ['nullable', Rule::in(['open', 'new', 'awaiting_payment', 'ready', 'out', 'needs_refund', 'completed', 'all'])],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $queue = $data['queue'] ?? 'open';
        $search = trim((string) ($data['q'] ?? ''));
        $query = Rental::query()->with('dress');
        switch ($queue) {
            case 'new': $query->where('status', 'pending')->where('payment_status', 'unpaid')
                    ->whereNull('paymongo_checkout_id')->whereNull('rental_paid_at');
                $this->unreviewed($query); break;
            case 'awaiting_payment': $this->approved($this->pendingOffline()); break;
            case 'ready': $query->whereIn('status', ['reserved', 'confirmed']); break;
            case 'out': $query->whereIn('status', ['picked_up', 'ongoing', 'late']); break;
            case 'needs_refund': $query->where('status', 'returned')->where('deposit_status', 'held'); break;
            case 'completed': $query->where(function ($q) {
                $q->where('status', 'cancelled')->orWhere(function ($returned) {
                    $returned->where('status', 'returned')->where('deposit_status', 'refunded')
                        ->whereNotNull('deposit_refunded_at');
                });
            }); break;
            case 'open': $query->where(function ($q) {
                $q->whereNotIn('status', ['returned', 'cancelled', 'payment_expired'])
                    ->orWhere(function ($returned) {
                        $returned->where('status', 'returned')->where(function ($due) {
                            $due->where('deposit_status', '!=', 'refunded')
                                ->orWhereNull('deposit_status')->orWhereNull('deposit_refunded_at');
                        });
                    });
            }); break;
            case 'all': break;
        }
        if ($search !== '') {
            $safe = str_replace(['%', '_'], ['\\%', '\\_'], $search);
            $query->where(function ($q) use ($safe) {
                $q->where('reference', 'like', '%'.$safe.'%')
                    ->orWhere('customer_name', 'like', '%'.$safe.'%')
                    ->orWhere('phone', 'like', '%'.$safe.'%');
            });
        }
        $rentals = $query->orderByRaw("CASE WHEN status='pending' THEN 0 WHEN status IN ('reserved','confirmed') THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')->paginate(15)->withQueryString();

        $counts = [
            'open' => Rental::where(function ($q) {
                $q->whereNotIn('status', ['returned', 'cancelled', 'payment_expired'])
                    ->orWhere(function ($returned) {
                        $returned->where('status', 'returned')->where(function ($due) {
                            $due->where('deposit_status', '!=', 'refunded')
                                ->orWhereNull('deposit_status')->orWhereNull('deposit_refunded_at');
                        });
                    });
            })->count(),
            'new' => $this->unreviewed($this->pendingOffline())->count(),
            'awaiting_payment' => $this->approved($this->pendingOffline())->count(),
            'ready' => Rental::whereIn('status', ['reserved', 'confirmed'])->count(),
            'out' => Rental::whereIn('status', ['picked_up', 'ongoing', 'late'])->count(),
            'needs_refund' => Rental::where('status', 'returned')->where('deposit_status', 'held')->count(),
            'completed' => Rental::where(function ($q) {
                $q->where('status', 'cancelled')->orWhere(function ($returned) {
                    $returned->where('status', 'returned')->where('deposit_status', 'refunded')
                        ->whereNotNull('deposit_refunded_at');
                });
            })->count(),
            'all' => Rental::count(),
        ];
        return view('admin.focus.bookings', compact('rentals', 'counts', 'queue', 'search'));
    }

    public function show(Rental $rental)
    {
        $rental->load(['dress', 'dressUnit']);
        $review = DB::table('borrow_admin_audit_logs')->where('rental_id', $rental->id)
            ->where('action', self::REVIEW_ACTION)->orderByDesc('id')->first();
        $audit = DB::table('borrow_admin_audit_logs')->where('rental_id', $rental->id)
            ->orderByDesc('id')->limit(6)->get();
        $hasConflict = $this->hasConflict($rental);
        $canManage = in_array(auth()->user()?->borrow_role, ['owner', 'manager'], true);
        $fulfillment = DB::table('borrow_fulfillments')->where('rental_id', $rental->id)->first();
        $hasPhysicalUnits = DB::table('borrow_dress_units')->where('dress_id', $rental->dress_id)->exists();
        $assignableUnits = (!$rental->dress_unit_id && in_array($rental->status, ['reserved', 'confirmed'], true))
            ? DB::table('borrow_dress_units')->where('dress_id', $rental->dress_id)
                ->where('is_active', true)->where('condition', 'ready')
                ->orderBy('unit_code')->get(['id', 'unit_code'])
            : collect();
        return view('admin.focus.review', compact('rental', 'review', 'audit', 'hasConflict', 'canManage', 'fulfillment', 'hasPhysicalUnits', 'assignableUnits'));
    }

    /** Attach a verified physical garment to a legacy paid booking, without changing payment. */
    public function assignUnit(Request $request, Rental $rental)
    {
        $this->authorizeManager($request);
        $data = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:borrow_dress_units,id'],
        ]);
        DB::transaction(function () use ($request, $rental, $data) {
            // Lock the dress before any booking/unit rows: the same order used by checkout.
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if ($locked->dress_unit_id || !in_array($locked->status, ['reserved', 'confirmed'], true) ||
                $locked->payment_status !== 'paid' || !$locked->rental_paid_at) {
                throw ValidationException::withMessages(['unit_id' => 'Only paid, not-yet-released legacy bookings can be assigned a unit.']);
            }
            $unit = DB::table('borrow_dress_units')->where('id', $data['unit_id'])->first();
            if (!$unit || (int) $unit->dress_id !== (int) $locked->dress_id ||
                !$unit->is_active || $unit->condition !== 'ready') {
                throw ValidationException::withMessages(['unit_id' => 'Choose a ready, active unit belonging to this dress.']);
            }
            // An unassigned legacy booking is a conservative hold on the entire variant.
            // Any overlapping unit booking or unassigned booking prevents reallocation.
            $conflict = Rental::query()->where('dress_id', $locked->dress_id)
                ->whereKeyNot($locked->id)->whereIn('status', Rental::BLOCKING_STATUSES)
                ->where(function ($query) use ($locked) {
                    $query->where(function ($dates) use ($locked) {
                        $dates->whereDate('start_date', '<=', $locked->return_date->toDateString())
                            ->whereDate('return_date', '>=', $locked->start_date->toDateString());
                    })->orWhere(function ($out) use ($locked) {
                        $out->whereIn('status', ['picked_up', 'ongoing', 'late'])
                            ->whereDate('start_date', '<=', $locked->return_date->toDateString());
                    });
                })->where(function ($query) use ($unit) {
                    $query->whereNull('dress_unit_id')->orWhere('dress_unit_id', $unit->id);
                })->exists();
            if ($conflict) {
                throw ValidationException::withMessages(['unit_id' => 'This garment is held for another rental. Choose another ready unit or resolve the conflict.']);
            }
            $locked->forceFill(['dress_unit_id' => $unit->id])->save();
            DB::table('borrow_admin_audit_logs')->insert([
                'admin_user_id' => $request->user()->id,
                'rental_id' => $locked->id, 'booking_reference' => $locked->reference,
                'action' => 'physical_unit_assigned', 'before_value' => 'unassigned',
                'after_value' => $unit->unit_code, 'external_reference' => null,
                'note' => 'Physical garment assigned before release; payment and deposit status unchanged.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
        return redirect()->route('admin.rentals.review', $rental)
            ->with('success', 'Physical dress unit assigned. You can now continue the handover checklist.');
    }

    /** Approves the REQUEST for offline payment, NOT money or a confirmed rental. */
    public function approve(Request $request, Rental $rental)
    {
        $this->authorizeManager($request);
        DB::transaction(function () use ($request, $rental) {
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending' || $locked->payment_status !== 'unpaid'
                || $locked->rental_paid_at || $locked->paymongo_checkout_id) {
                throw ValidationException::withMessages(['booking' => 'Only unpaid offline requests can be reviewed.']);
            }
            $today = now('Asia/Manila')->toDateString();
            if ($locked->return_date?->toDateString() < $today) {
                throw ValidationException::withMessages(['booking' => 'The rental period has already ended. Create a new future-dated reservation.']);
            }
            if ($locked->start_date?->toDateString() < $today && !$request->boolean('confirm_started')) {
                throw ValidationException::withMessages(['confirm_started' => 'Confirm that you checked this already-started rental directly with the customer.']);
            }
            if ($this->hasConflict($locked)) {
                throw ValidationException::withMessages(['booking' => 'Possible overlapping physical-unit reservation. Resolve the conflict before approving.']);
            }
            $exists = DB::table('borrow_admin_audit_logs')->where('rental_id', $locked->id)
                ->where('action', self::REVIEW_ACTION)->exists();
            if (!$exists) {
                DB::table('borrow_admin_audit_logs')->insert([
                    'admin_user_id' => $request->user()->id,
                    'rental_id' => $locked->id,
                    'booking_reference' => $locked->reference,
                    'action' => self::REVIEW_ACTION,
                    'before_value' => 'needs_review',
                    'after_value' => 'reviewed_awaiting_payment',
                    'external_reference' => null,
                    'note' => 'Admin reviewed the request. No rental payment verified; no status change or notification sent.',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }, 3);
        return redirect()->route('admin.rentals.review', $rental)->with('success',
            'Request approved for offline payment. It remains Pending and Unpaid until funds are verified. Contact the customer separately.');
    }

    /** Reuse the already-authorized, audited offline receipt action unchanged. */
    public function verifyPayment(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $this->authorizeManager($request);
        if (!$this->approved($this->pendingOffline()->whereKey($rental->id))->exists()) {
            throw ValidationException::withMessages(['booking' => 'Review and approve the request before recording payment.']);
        }
        if ($rental->return_date?->toDateString() < now('Asia/Manila')->toDateString()
            || $this->hasConflict($rental)) {
            throw ValidationException::withMessages(['booking' => 'Resolve an ended rental period or inventory conflict before verifying payment.']);
        }
        app(RentalController::class)->verifyRentalPayment($request, $rental, $sheets);
        return redirect()->route('admin.rentals.review', $rental);
    }

    /** Reuse existing cancellation state machine and audit. */
    public function cancel(Request $request, Rental $rental, GoogleSheetsBookingSync $sheets)
    {
        $this->authorizeManager($request);
        $request->merge(['status' => 'cancelled']);
        app(RentalController::class)->updateStatus($request, $rental, $sheets);
        return redirect()->route('admin.rentals.review', $rental);
    }

    private function authorizeManager(Request $request): void
    {
        abort_unless(in_array($request->user()?->borrow_role, ['owner', 'manager'], true), 403);
    }

    /**
     * A legacy unassigned hold blocks the entire variant; an assigned hold
     * blocks the same unit. The current reservation is excluded.
     */
    private function hasConflict(Rental $rental): bool
    {
        if (!$rental->start_date || !$rental->return_date) return true;
        $query = Rental::query()->where('dress_id', $rental->dress_id)
            ->where('id', '!=', $rental->id)
            ->whereIn('status', Rental::BLOCKING_STATUSES)
            ->where(function ($q) use ($rental) {
                $q->where(function ($dates) use ($rental) {
                    $dates->whereDate('start_date', '<=', $rental->return_date->toDateString())
                        ->whereDate('return_date', '>=', $rental->start_date->toDateString());
                })->orWhere(function ($out) use ($rental) {
                    $out->whereIn('status', ['picked_up', 'ongoing', 'late'])
                        ->whereDate('start_date', '<=', $rental->return_date->toDateString());
                });
            });
        if ($rental->dress_unit_id) {
            $query->where(function ($q) use ($rental) {
                $q->whereNull('dress_unit_id')->orWhere('dress_unit_id', $rental->dress_unit_id);
            });
        }
        return $query->exists();
    }
}
