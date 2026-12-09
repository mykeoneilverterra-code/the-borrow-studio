<?php

namespace App\Http\Controllers;

use App\Models\Dress;
use App\Models\Rental;
use App\Services\DressAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use App\Http\Requests\StoreBookingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function store(StoreBookingRequest $request, DressAvailability $availability)
    {
        $data = $request->validated();

        // Offline-only reservation requests. Never require gateway credentials
        // and never claim funds were paid by simply submitting this form.

        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['start_date'], 'Asia/Manila');
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $data['return_date'], 'Asia/Manila');
        $days = (int) $start->diffInDays($end) + 1; // Inclusive: Day 1 rental/delivery start, Day 3 return.
        $standardDays = (int) config('borrow_terms.standard_days', 3);
        if ($days < $standardDays) {
            throw ValidationException::withMessages(['return_date' => 'The standard rental lasts at least '.$standardDays.' calendar days.']);
        }
        $limit = (int) config('borrow_terms.maximum_days', 14);
        if ($days > $limit) {
            throw ValidationException::withMessages(['return_date' => 'Please contact the studio for a rental longer than '.$limit.' days.']);
        }
        $extraDays = max(0, $days - (int) config('borrow_terms.standard_days', 3));
        // Compute the amount ONLY on the server; never trust customer-calculated totals.
        $rentalFee = (float) config('borrow_terms.rental_fee', 500)
            + $extraDays * (float) config('borrow_terms.extra_day_fee', 200);
        $depositDue = (float) config('borrow_terms.security_deposit', 1000);

        // Courier delivery is the only offered fulfillment method. Older clients may
        // omit this field; record the same courier-only policy in booking notes.
        // This preference does not represent an actual dispatch or payment.
        $preferences = ['Preferred handover: Delivery / courier'];
        if (isset($data['payment_preference'])) {
            $paymentLabels = ['cash' => 'Cash', 'gcash' => 'GCash (manual)', 'bank_transfer' => 'Bank transfer (manual)'];
            $preferences[] = 'Payment preference (unverified): '.$paymentLabels[$data['payment_preference']];
        }
        if (!empty($data['notes'])) {
            $preferences[] = $data['notes'];
        }
        $bookingNotes = $preferences === [] ? null : implode("\n", $preferences);

        $rental = DB::transaction(function () use ($data, $start, $end, $rentalFee, $depositDue, $availability, $bookingNotes) {
            $dress = Dress::query()->whereKey($data['dress_id'])->lockForUpdate()->firstOrFail();
            if (!$dress->is_active) {
                throw ValidationException::withMessages(['dress_id' => 'This dress is currently unavailable.']);
            }
            // The parent row lock serializes checkout holds and unit maintenance
            // for this dress in MySQL. The public preview is rechecked here.
            $stock = $availability->assess($dress, $start->toDateString(), $end->toDateString());
            if (!$stock['available']) {
                throw ValidationException::withMessages(['start_date' => 'No ready dress unit is available for those dates, or checkout holds them.']);
            }
            return Rental::create([
                'dress_id' => $dress->id,
                'dress_unit_id' => $stock['unit_id'],
                'reference' => 'TBR-'.strtoupper(Str::random(12)),
                'customer_name' => $data['customer_name'],
                'email' => null,
                'delivery_address' => $data['delivery_address'],
                'phone' => $data['phone'],
                'gcash_number' => $data['gcash_number'] ?? null,
                'start_date' => $start->toDateString(),
                'return_date' => $end->toDateString(),
                'rental_total' => $rentalFee,
                'security_deposit' => $depositDue,
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'deposit_status' => 'not_collected',
                'payment_expires_at' => null, // Not a temporary provider checkout hold.
                'notes' => $bookingNotes,
            ]);
        }, 3);

        // A signed status link lets the customer check their request without
        // disclosing it to arbitrary visitors or redirecting to any payment provider.
        $statusUrl = URL::temporarySignedRoute(
            'booking.payment.status', now()->addDays(30), ['rental' => $rental->reference]
        );
        return redirect($statusUrl);
    }

    public function paymentStatus(Rental $rental)
    {
        // Only a signed link can show this booking status; never infer payment
        // from the PayMongo browser redirect.
        $rental->loadMissing('dress');
        return view('storefront.payment-status', compact('rental'));
    }

    public function received() { return view('storefront.received'); }
}
