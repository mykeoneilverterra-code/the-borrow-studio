<?php

namespace App\Http\Controllers;

use App\Models\Dress;
use App\Models\Rental;
use App\Services\PayMongoCheckout;
use App\Services\CheckoutRejected;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class BookingController extends Controller
{
    public function store(Request $request, PayMongoCheckout $paymongo)
    {
        $data = $request->validate([
            'dress_id' => ['required', 'integer', 'exists:dresses,id'],
            'customer_name' => ['required', 'string', 'max:150'],
            'delivery_address' => ['required', 'string', 'max:1000'],
            'phone' => ['required', 'string', 'max:40'],
            'gcash_number' => ['required', 'regex:/^09\d{9}$/'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Manila')->toDateString()],
            'return_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'accept_terms' => ['required', 'accepted'],
        ]);

        // Fail BEFORE writing a pending hold if test payments cannot be started.
        if (config('paymongo.test_mode') !== true ||
            !str_starts_with((string) config('paymongo.secret_key'), 'sk_test_')) {
            throw ValidationException::withMessages(['dress_id' => 'Test checkout is not configured. Contact the studio.']);
        }

        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['start_date'], 'Asia/Manila');
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $data['return_date'], 'Asia/Manila');
        $days = (int) $start->diffInDays($end) + 1; // Inclusive: Day 1 pickup, Day 3 return.
        $limit = (int) config('borrow_terms.maximum_days', 14);
        if ($days > $limit) {
            throw ValidationException::withMessages(['return_date' => 'Please contact the studio for a rental longer than '.$limit.' days.']);
        }
        $extraDays = max(0, $days - (int) config('borrow_terms.standard_days', 3));
        // Compute the amount ONLY on the server; never trust customer-calculated totals.
        $rentalFee = (float) config('borrow_terms.rental_fee', 500)
            + $extraDays * (float) config('borrow_terms.extra_day_fee', 200);
        $depositDue = (float) config('borrow_terms.security_deposit', 1000);

        $rental = DB::transaction(function () use ($data, $start, $end, $rentalFee, $depositDue) {
            $dress = Dress::query()->whereKey($data['dress_id'])->lockForUpdate()->firstOrFail();
            if (!$dress->is_active) {
                throw ValidationException::withMessages(['dress_id' => 'This dress is currently unavailable.']);
            }
            $overlap = Rental::query()->where('dress_id', $dress->id)
                ->whereIn('status', Rental::BLOCKING_STATUSES)
                ->whereDate('start_date', '<=', $end->toDateString())
                ->whereDate('return_date', '>=', $start->toDateString())->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['start_date' => 'Those dates are taken or temporarily held for checkout.']);
            }
            return Rental::create([
                'dress_id' => $dress->id,
                'reference' => 'TBR-'.strtoupper(Str::random(12)),
                'customer_name' => $data['customer_name'],
                'email' => null,
                'delivery_address' => $data['delivery_address'],
                'phone' => $data['phone'],
                'gcash_number' => $data['gcash_number'],
                'start_date' => $start->toDateString(),
                'return_date' => $end->toDateString(),
                'rental_total' => $rentalFee,
                'security_deposit' => $depositDue,
                'status' => 'pending_payment',
                'payment_status' => 'unpaid',
                'deposit_status' => 'not_collected',
                'payment_expires_at' => now()->addMinutes(max(5, (int) config('paymongo.hold_minutes', 15))),
                'notes' => $data['notes'] ?? null,
            ]);
        }, 3);

        $returnUrl = URL::temporarySignedRoute(
            'booking.payment.status', now()->addDays(2), ['rental' => $rental->reference]
        );

        try {
            $session = $paymongo->create($rental->load('dress'), $returnUrl, $returnUrl);
            $rental->update([
                'paymongo_checkout_id' => $session['id'],
                'paymongo_checkout_url' => $session['url'],
            ]);
            return redirect()->away($session['url']);
        } catch (Throwable $e) {
            // An explicit PayMongo 4xx rejection creates no payable session;
            // release that hold. Network failures are ambiguous: retain it for review.
            $rental->update(['status' => $e instanceof CheckoutRejected
                ? 'payment_expired' : 'payment_review']);
            Log::warning('PayMongo checkout setup needs review.', [
                'booking_reference' => $rental->reference,
                'error_type' => get_class($e),
            ]);
            return redirect()->route('dresses.show', $rental->dress->slug)->withErrors([
                'checkout' => 'Could not open checkout. Please contact the studio with reference '.$rental->reference.
                    '; do not place a second booking for the same dates.',
            ])->withInput();
        }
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
