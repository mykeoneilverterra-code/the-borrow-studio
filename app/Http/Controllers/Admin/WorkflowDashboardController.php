<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rental;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only operations dashboard. Existing rental/payment/inventory controllers
 * remain authoritative for actions and permissions.
 */
class WorkflowDashboardController extends Controller
{
    public function index()
    {
        $today = now('Asia/Manila')->toDateString();
        $weekEnd = now('Asia/Manila')->addDays(7)->toDateString();

        // Offline booking requests must not be omitted from the action list merely
        // because they have not yet been paid or formally reserved.
        $pendingOffline = Rental::query()
            ->where('status', 'pending')
            ->where('payment_status', 'unpaid')
            ->whereNull('rental_paid_at')
            ->whereNull('paymongo_checkout_id');
        // Reviewed requests must move to Awaiting Payment, not stay in the New inbox.
        $reviewed = function ($query, bool $approved): void {
            $predicate = $approved ? 'whereExists' : 'whereNotExists';
            $query->{$predicate}(function ($audit) {
                $audit->selectRaw('1')
                    ->from('borrow_admin_audit_logs')
                    ->whereColumn('borrow_admin_audit_logs.rental_id', 'rentals.id')
                    ->where('borrow_admin_audit_logs.action', 'offline_request_review_approved');
            });
        };
        $requestsQuery = clone $pendingOffline;
        $reviewed($requestsQuery, false);
        $requestCount = (clone $requestsQuery)->count();
        $requests = (clone $requestsQuery)->with('dress')->latest()->limit(8)->get();
        $awaitingPaymentQuery = clone $pendingOffline;
        $reviewed($awaitingPaymentQuery, true);
        $awaitingPaymentCount = $awaitingPaymentQuery->count();

        // An old Reserved record without a verified payment is an anomaly,
        // not proof that money was received.
        $paymentIssuesQuery = Rental::query()
            ->whereIn('status', ['reserved', 'confirmed'])
            ->where(function ($q) {
                $q->where('payment_status', '!=', 'paid')
                    ->orWhereNull('payment_status')
                    ->orWhereNull('rental_paid_at');
            });
        $paymentIssueCount = (clone $paymentIssuesQuery)->count();
        $paymentIssues = (clone $paymentIssuesQuery)->with('dress')->latest()->limit(5)->get();

        $depositDueCount = Rental::query()
            ->whereIn('status', ['reserved', 'confirmed'])
            ->where('payment_status', 'paid')->whereNotNull('rental_paid_at')
            ->where('deposit_status', 'not_collected')->count();

        $returnsQuery = Rental::query()
            ->whereIn('status', ['picked_up', 'ongoing', 'late'])
            ->whereDate('return_date', '<=', $weekEnd);
        $returnsDueCount = (clone $returnsQuery)->count();
        $returns = (clone $returnsQuery)->with('dress')->orderBy('return_date')->limit(6)->get();

        $refundsDueCount = Rental::query()
            ->where('status', 'returned')->where('deposit_status', 'held')->count();

        $pickupCount = Rental::query()
            ->whereIn('status', ['reserved', 'confirmed'])
            ->where('payment_status', 'paid')->whereNotNull('rental_paid_at')
            ->whereDate('start_date', $today)->count();

        $pendingExtensions = Schema::hasTable('borrow_rental_extensions')
            ? DB::table('borrow_rental_extensions')->where('status', 'pending')->count()
            : 0;

        $totalBookings = Rental::query()->count();
        $cancelledCount = Rental::query()->where('status', 'cancelled')->count();
        $recent = Rental::query()->with('dress')->latest()->limit(8)->get();

        $actionCount = $requestCount + $awaitingPaymentCount + $paymentIssueCount + $depositDueCount
            + $returnsDueCount + $refundsDueCount + $pendingExtensions;

        return view('admin.focus.dashboard', compact(
            'today', 'requestCount', 'requests', 'awaitingPaymentCount', 'paymentIssueCount', 'paymentIssues',
            'depositDueCount', 'returnsDueCount', 'refundsDueCount', 'returns', 'pickupCount',
            'pendingExtensions', 'totalBookings', 'cancelledCount', 'recent', 'actionCount'
        ));
    }
}
