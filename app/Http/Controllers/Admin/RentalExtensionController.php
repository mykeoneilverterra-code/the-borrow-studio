<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dress;
use App\Models\Rental;
use App\Services\BorrowStudioAudit;
use App\Services\GoogleSheetsBookingSync;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class RentalExtensionController extends Controller
{
    public function index()
    {
        $requests = DB::table('borrow_rental_extensions as ext')
            ->join('rentals', 'rentals.id', '=', 'ext.rental_id')
            ->join('dresses', 'dresses.id', '=', 'rentals.dress_id')
            ->select('ext.*', 'rentals.reference', 'rentals.customer_name', 'rentals.status as rental_status',
                'dresses.name as dress_name', 'rentals.dress_id')
            ->orderByRaw("CASE WHEN ext.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('ext.id')->paginate(20);
        return view('admin.studio.extensions', compact('requests'));
    }

    private function manager(Request $request): void
    {
        abort_unless(in_array($request->user()->borrow_role, ['owner', 'manager'], true), 403);
    }

    public function approve(Request $request, int $extension, GoogleSheetsBookingSync $sheets)
    {
        $this->manager($request);
        $data = $request->validate([
            'payment_method' => ['nullable', Rule::in(['cash', 'gcash', 'bank_transfer'])],
            'payment_reference' => ['nullable', 'string', 'min:3', 'max:160'],
            'payment_amount' => ['required', 'numeric', 'min:0.01'],
            'confirmed_received' => ['required', 'accepted'],
        ]);
        $method = $data['payment_method'] ?? 'manual';
        $reference = trim((string) ($data['payment_reference'] ?? ''));
        if ($method !== 'cash' && $reference === '') {
            throw ValidationException::withMessages([
                'payment_reference' => 'Enter the actual GCash or bank transfer reference.',
            ]);
        }
        // Read the dress_id for lock ordering; reload all values after locking.
        $current = DB::table('borrow_rental_extensions')->find($extension);
        abort_unless($current, 404);
        $snapshot = Rental::findOrFail($current->rental_id);
        $rentalId = DB::transaction(function () use ($request, $data, $method, $reference, $extension, $snapshot) {
            Dress::query()->whereKey($snapshot->dress_id)->lockForUpdate()->firstOrFail();
            $rental = Rental::query()->whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            $ext = DB::table('borrow_rental_extensions')->where('id', $extension)->lockForUpdate()->first();
            if (!$ext || (int) $ext->rental_id !== (int) $rental->id || $ext->status !== 'pending') {
                throw ValidationException::withMessages(['payment_reference' => 'This extension request has already been reviewed.']);
            }
            if ($rental->status === 'cancelled' || $rental->status === 'returned' ||
                !in_array($rental->status, ['reserved','confirmed','picked_up','ongoing','late'], true) ||
                $rental->payment_status !== 'paid' || !$rental->rental_paid_at) {
                throw ValidationException::withMessages(['payment_reference' => 'The rental must be paid and active before extension approval.']);
            }
            if ($rental->return_date->toDateString() !== $ext->original_return_date) {
                throw ValidationException::withMessages(['payment_reference' => 'The return date changed. Ask the customer to submit a fresh extension request.']);
            }
            $newEnd = CarbonImmutable::parse($ext->requested_return_date, 'Asia/Manila');
            $oldEnd = CarbonImmutable::parse($ext->original_return_date, 'Asia/Manila');
            $start = CarbonImmutable::parse($rental->start_date->toDateString(), 'Asia/Manila');
            $extraDays = (int) $oldEnd->diffInDays($newEnd);
            if ($newEnd->lt(CarbonImmutable::today('Asia/Manila')) ||
                $newEnd->lte($oldEnd) || $extraDays < 1 ||
                (int) $start->diffInDays($newEnd) + 1 > (int) config('borrow_terms.maximum_days', 14)) {
                throw ValidationException::withMessages(['payment_reference' => 'The requested dates are invalid.']);
            }
            $fee = $extraDays * (float) config('borrow_terms.extra_day_fee', 200);
            if ((int) round(((float) $data['payment_amount']) * 100) !== (int) round($fee * 100)) {
                throw ValidationException::withMessages(['payment_amount' => 'The verified extension payment must be exactly ₱'.number_format($fee, 2).'.']);
            }
            // A request doesn't reserve extra days. Another booking may have taken
            // them; recheck under the dress lock at the moment of approval.
            $overlap = Rental::query()->where('dress_id', $rental->dress_id)
                ->whereKeyNot($rental->id)
                ->whereIn('status', Rental::BLOCKING_STATUSES)
                ->where(function ($q) use ($oldEnd, $newEnd) {
                    $newStart = $oldEnd->addDay()->toDateString();
                    $q->where(function ($dates) use ($newStart, $newEnd) {
                        $dates->where('start_date', '<=', $newEnd->toDateString())
                            ->where('return_date', '>=', $newStart);
                    })->orWhere(function ($out) use ($newEnd) {
                        $out->whereIn('status', ['picked_up','ongoing','late'])
                            ->where('start_date', '<=', $newEnd->toDateString());
                    });
                });
            if ($rental->dress_unit_id !== null) {
                $overlap->where(function ($q) use ($rental) {
                    $q->whereNull('dress_unit_id')->orWhere('dress_unit_id', $rental->dress_unit_id);
                });
            }
            if ($overlap->exists()) {
                throw ValidationException::withMessages(['payment_reference' => 'The extended dates conflict with another booking. Do not approve or release the dress.']);
            }
            $receipt = $reference !== ''
                ? $reference
                : 'CASH-EXT-'.$rental->reference.'-'.$extension;
            $before = $rental->return_date->toDateString();
            $rental->forceFill([
                'return_date' => $newEnd->toDateString(),
                'rental_total' => round((float) $rental->rental_total + $fee, 2),
            ])->save();
            DB::table('borrow_rental_extensions')->where('id', $extension)->update([
                'status' => 'approved', 'extra_days' => $extraDays, 'extra_fee' => $fee,
                'payment_reference' => $receipt,
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'updated_at' => now(),
            ]);
            BorrowStudioAudit::write($request->user()->id, 'extension_approved', $rental->id,
                $rental->reference, $before, $newEnd->toDateString(), $receipt,
                'Method: '.str_replace('_', ' ', $method).'. Verified extension payment ₱'.number_format($fee, 2).' for '.$extraDays.' additional day(s); no online charge.');
            return $rental->id;
        }, 3);
        $ok = $sheets->sync(Rental::with('dress')->findOrFail($rentalId));
        return redirect()->route('admin.rentals.show', $rentalId)->with($ok ? 'success' : 'warning',
            $ok ? 'Extension approved, paid and synchronized.' : 'Extension approved in MySQL. Retry Google Sheets sync from this rental.');
    }

    public function reject(Request $request, int $extension)
    {
        $this->manager($request);
        $data = $request->validate(['note' => ['required', 'string', 'min:6', 'max:1000']]);
        $current = DB::table('borrow_rental_extensions')->find($extension);
        abort_unless($current, 404);
        $snapshot = Rental::findOrFail($current->rental_id);
        DB::transaction(function () use ($request, $data, $extension, $snapshot) {
            Dress::query()->whereKey($snapshot->dress_id)->lockForUpdate()->firstOrFail();
            $rental = Rental::query()->whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            $ext = DB::table('borrow_rental_extensions')->where('id', $extension)->lockForUpdate()->first();
            if (!$ext || (int) $ext->rental_id !== (int) $rental->id || $ext->status !== 'pending') {
                throw ValidationException::withMessages(['note' => 'This extension request has already been reviewed.']);
            }
            DB::table('borrow_rental_extensions')->where('id', $extension)->update([
                'status' => 'rejected', 'review_note' => trim($data['note']),
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'updated_at' => now(),
            ]);
            BorrowStudioAudit::write($request->user()->id, 'extension_rejected', $rental->id,
                $rental->reference, $ext->original_return_date, $ext->requested_return_date, null,
                trim($data['note']));
        }, 3);
        return redirect()->route('admin.studio.extensions')->with('success', 'Extension request rejected. Current return date was not changed.');
    }
}
