<?php

namespace App\Http\Controllers;

use App\Models\Dress;
use App\Models\Rental;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * No customer account required. A reference alone never reveals customer data:
 * the customer must also supply the phone number on the original booking.
 */
class BookingTrackingController extends Controller
{
    private function verifiedRental(string $reference, string $phone): Rental
    {
        $rental = Rental::query()->where('reference', strtoupper(trim($reference)))->first();
        $normalize = static function (string $value): string {
            $digits = preg_replace('/\D+/', '', $value);
            return str_starts_with($digits, '63') ? '0'.substr($digits, 2) : $digits;
        };
        if (!$rental || !$rental->phone ||
            !hash_equals($normalize((string) $rental->phone), $normalize($phone))) {
            throw ValidationException::withMessages([
                'reference' => 'We could not match those booking details. Check your reference and phone number.',
            ]);
        }
        return $rental;
    }

    public function index()
    {
        return view('storefront.track', ['rental' => null, 'extension' => null, 'fulfillment' => null]);
    }

    public function lookup(Request $request)
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'max:40'],
        ]);
        $rental = $this->verifiedRental($data['reference'], $data['phone'])->load('dress');
        $extension = DB::table('borrow_rental_extensions')
            ->where('rental_id', $rental->id)->latest('id')->first();
        // Read actual recorded handover, not merely the customer preference.
        // Historical pickup records must not be presented as courier dispatches.
        $fulfillment = DB::table('borrow_fulfillments')
            ->where('rental_id', $rental->id)->first(['method']);
        return view('storefront.track', compact('rental', 'extension', 'fulfillment'));
    }

    public function requestExtension(Request $request)
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'max:40'],
            'requested_return_date' => ['required', 'date_format:Y-m-d'],
        ]);
        $verified = $this->verifiedRental($data['reference'], $data['phone']);
        $newEnd = CarbonImmutable::createFromFormat('!Y-m-d', $data['requested_return_date'], 'Asia/Manila');
        DB::transaction(function () use ($verified, $newEnd) {
            // Same lock ordering as checkout and other admin financial actions.
            Dress::query()->whereKey($verified->dress_id)->lockForUpdate()->firstOrFail();
            $rental = Rental::query()->whereKey($verified->id)->lockForUpdate()->firstOrFail();
            if (!in_array($rental->status, ['reserved','confirmed','picked_up','ongoing','late'], true) ||
                $rental->payment_status !== 'paid' || !$rental->rental_paid_at) {
                throw ValidationException::withMessages([
                    'requested_return_date' => 'Extensions can be requested only after the rental fee is verified.',
                ]);
            }
            $oldEnd = CarbonImmutable::parse($rental->return_date->toDateString(), 'Asia/Manila');
            $start = CarbonImmutable::parse($rental->start_date->toDateString(), 'Asia/Manila');
            if ($newEnd->lte($oldEnd) || $newEnd->lt(CarbonImmutable::today('Asia/Manila'))) {
                throw ValidationException::withMessages([
                    'requested_return_date' => 'Choose a future return date later than your current return date.',
                ]);
            }
            $days = (int) $start->diffInDays($newEnd) + 1;
            if ($days > (int) config('borrow_terms.maximum_days', 14)) {
                throw ValidationException::withMessages([
                    'requested_return_date' => 'The maximum rental period is '.config('borrow_terms.maximum_days', 14).' days. Contact the studio for special arrangements.',
                ]);
            }
            if (DB::table('borrow_rental_extensions')
                ->where('rental_id', $rental->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages([
                    'requested_return_date' => 'There is already an extension request awaiting studio review.',
                ]);
            }
            $extraDays = (int) $oldEnd->diffInDays($newEnd);
            DB::table('borrow_rental_extensions')->insert([
                'rental_id' => $rental->id,
                'original_return_date' => $oldEnd->toDateString(),
                'requested_return_date' => $newEnd->toDateString(),
                'extra_days' => $extraDays,
                'extra_fee' => $extraDays * (float) config('borrow_terms.extra_day_fee', 200),
                'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
        return redirect()->route('booking.track')->with('success',
            'Extension request received. Approval is not guaranteed; the studio must check availability and verify any extra payment first.');
    }
}
