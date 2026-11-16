<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rental;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Compact Overview V5: urgent returns & shipping, payment-safe counts. */
class DashboardController extends Controller
{
    public function index()
    {
        $now = Carbon::now('Asia/Manila');
        $today = $now->toDateString();
        $through = $now->copy()->addDays(6)->toDateString();
        $reserved = ['reserved', 'confirmed'];
        $out = ['picked_up', 'ongoing', 'late'];

        $unverified = Rental::query()->whereIn('status', $reserved)
            ->where(function ($q) {
                $q->where('payment_status', '!=', 'paid')
                    ->orWhereNull('payment_status')
                    ->orWhereNull('rental_paid_at');
            });
        $unverifiedCount = (clone $unverified)->count();
        $firstUnverified = (clone $unverified)->latest()->first();
        $reviewCount = Rental::where('status', 'payment_review')->count();

        $returnsTodayQuery = Rental::query()->whereIn('status', $out)
            ->whereDate('return_date', $today);
        $returnsTodayCount = (clone $returnsTodayQuery)->count();
        $firstReturnToday = (clone $returnsTodayQuery)->orderBy('return_date')->first();

        $lateQuery = Rental::query()->whereIn('status', $out)
            ->whereDate('return_date', '<', $today);
        $lateCount = (clone $lateQuery)->count();
        $firstLate = (clone $lateQuery)->orderBy('return_date')->first();

        $unshipped = Rental::query()->whereIn('status', $reserved)
            ->where('payment_status', 'paid')->whereNotNull('rental_paid_at');
        // No polymorphic fulfillment relation required: existing table uses rental_id.
        $unshipped->whereNotIn('id', DB::table('borrow_fulfillments')
            ->select('rental_id')->whereNotNull('dispatched_at'));

        $readyToShip = (clone $unshipped)
            ->where('deposit_status', 'held')->whereNotNull('deposit_received_at')
            ->whereDate('start_date', '<=', $through);
        $readyCount = (clone $readyToShip)->count();
        $firstReady = (clone $readyToShip)->orderBy('start_date')->first();

        $depositNeeded = (clone $unshipped)
            ->where(function ($q) {
                $q->where('deposit_status', '!=', 'held')
                    ->orWhereNull('deposit_status')
                    ->orWhereNull('deposit_received_at');
            })
            ->whereDate('start_date', '<=', $through);
        $depositNeededCount = (clone $depositNeeded)->count();
        $firstDepositNeeded = (clone $depositNeeded)->orderBy('start_date')->first();

        $dispatchToday = (clone $unshipped)
            ->whereDate('start_date', $today)->count();

        $pickupSchedule = (clone $unshipped)->with('dress')
            ->whereDate('start_date', '>=', $today)
            ->whereDate('start_date', '<=', $through)
            ->orderBy('start_date')->limit(12)->get();
        $returnSchedule = Rental::with('dress')->whereIn('status', $out)
            ->whereDate('return_date', '>=', $today)
            ->whereDate('return_date', '<=', $through)
            ->orderBy('return_date')->limit(12)->get();

        $schedule = $pickupSchedule->map(fn (Rental $r) => [
            'date' => $r->start_date,
            'kind' => ($r->deposit_status === 'held' && $r->deposit_received_at)
                ? 'Ready for pickup / shipping' : 'Pickup / shipping · deposit needed',
            'rental' => $r,
        ])->concat($returnSchedule->map(fn (Rental $r) => [
            'date' => $r->return_date,
            'kind' => 'Return due',
            'rental' => $r,
        ]))->sortBy(fn ($entry) => $entry['date']->format('Y-m-d'))
            ->take(3)->values();

        $syncErrorCount = 0;
        if (Schema::hasTable('borrow_sync_attempts')) {
            $latest = DB::table('borrow_sync_attempts')
                ->selectRaw('MAX(id) AS id')->groupBy('rental_id');
            $syncErrorCount = DB::table('borrow_sync_attempts as a')
                ->joinSub($latest, 'latest', fn ($join) => $join->on('latest.id', '=', 'a.id'))
                ->where('a.succeeded', false)->count();
        }

        // Urgent operational work comes first so a 3-alert dashboard never hides today's returns.
        $alerts = collect();
        if ($returnsTodayCount) $alerts->push([
            'title' => "{$returnsTodayCount} dress(es) for return TODAY",
            'detail' => 'Confirm the return, inspect condition and record the handover.',
            'url' => route('admin.rentals.show', $firstReturnToday), 'type' => 'urgent',
        ]);
        if ($readyCount) $alerts->push([
            'title' => "{$readyCount} dress(es) ready to ship / release",
            'detail' => 'Rental paid and deposit received. Record actual dispatch when handed over.',
            'url' => route('admin.rentals.show', $firstReady), 'type' => 'ready',
        ]);
        if ($lateCount) $alerts->push([
            'title' => "{$lateCount} OVERDUE return(s)",
            'detail' => 'Follow up on dresses still out after the expected return date.',
            'url' => route('admin.rentals.show', $firstLate), 'type' => 'urgent',
        ]);
        if ($depositNeededCount) $alerts->push([
            'title' => "{$depositNeededCount} upcoming dispatch(es) need deposit",
            'detail' => 'Rental payment is verified; collect and verify deposit before release.',
            'url' => route('admin.rentals.show', $firstDepositNeeded), 'type' => 'warning',
        ]);
        if ($unverifiedCount) $alerts->push([
            'title' => "{$unverifiedCount} Reserved booking(s) lack verified payment",
            'detail' => 'Legacy statuses need review. Do not release or manually mark Paid.',
            'url' => route('admin.rentals.show', $firstUnverified), 'type' => 'warning',
        ]);
        if ($reviewCount) $alerts->push([
            'title' => "{$reviewCount} payment-review hold(s)",
            'detail' => 'Provider state is uncertain; keep dates blocked until reconciled.',
            'url' => route('admin.rentals.index', ['status' => 'payment_review']), 'type' => 'warning',
        ]);
        if ($syncErrorCount) $alerts->push([
            'title' => "{$syncErrorCount} Google Sheets sync(s) need retry",
            'detail' => 'MySQL remains the source of truth; review the last sync result.',
            'url' => route('admin.studio.notifications'), 'type' => 'warning',
        ]);

        $stats = [
            'bookings' => Rental::count(),
            'reserved' => Rental::whereIn('status', $reserved)->count(),
            'due_today' => $returnsTodayCount + $dispatchToday,
            'payment_review' => $unverifiedCount + $reviewCount,
        ];
        $recent = Rental::with('dress')->latest()->limit(3)->get();
        return view('admin.dashboard', compact('stats', 'alerts', 'schedule', 'recent',
            'returnsTodayCount', 'readyCount', 'lateCount'));
    }
}
