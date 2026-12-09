<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBorrowPermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');
        if (!$user || !$user->is_admin || !$user->borrow_active) abort(403);
        $role = (string) $user->borrow_role;
        if (!in_array($role, ['owner', 'manager', 'staff'], true)) abort(403);

        $route = $request->route()?->getName() ?? '';
        // Role checks on existing Phase 2 routes as well as new operations routes.
        $ownerOnly = ['admin.studio.staff.index', 'admin.studio.staff.store',
            'admin.studio.staff.update', 'admin.studio.settings.update',
            'admin.studio.model-photos.upload', 'admin.studio.model-photos.decision',
            'admin.studio.model-photos.stage-draft'];
        $managerOnly = [
            'admin.dresses.create', 'admin.dresses.store', 'admin.dresses.edit',
            'admin.dresses.update', 'admin.dresses.destroy',
            'admin.rentals.status', 'admin.rentals.payment.verify', 'admin.rentals.deposit.verify',
            'admin.rentals.review.assign-unit',
            'admin.studio.extensions.approve', 'admin.studio.extensions.reject',
            'admin.rentals.deposit.refund', 'admin.studio.units.store',
            'admin.studio.units.update', 'admin.studio.fulfillment.dispatch',
            'admin.studio.fulfillment.deliver', 'admin.studio.fulfillment.return',
        ];
        if (in_array($route, $ownerOnly, true) && $role !== 'owner') abort(403);
        if (in_array($route, $managerOnly, true) && $role === 'staff') abort(403);
        // Protect older legacy reservations from being marked Confirmed while unpaid.
        // Payment status can change only through verified external evidence or the protected offline receipt action.
        if ($route === 'admin.rentals.status' && $request->input('status') === 'confirmed') {
            $rental = $request->route('rental');
            if ($rental instanceof \App\Models\Rental &&
                ($rental->payment_status !== 'paid' || !$rental->rental_paid_at)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'status' => 'Payment must be verified before confirming this reservation.',
                ]);
            }
        }
        return $next($request);
    }
}
