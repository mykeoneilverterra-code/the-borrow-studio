<?php

namespace App\Services;

use App\Models\Dress;
use App\Models\Rental;
use Illuminate\Support\Facades\DB;

/**
 * Read-only stock assessment. BookingController locks the parent dress row
 * BEFORE using this service and creating a hold; a public availability check
 * is advisory, not an inventory reservation.
 */
class DressAvailability
{
    /** @return array{available: bool, remaining: int, unit_id: ?int, mode: string} */
    public function assess(Dress $dress, string $startDate, string $returnDate): array
    {
        if (!$dress->is_active) {
            return ['available' => false, 'remaining' => 0, 'unit_id' => null, 'mode' => 'inactive'];
        }

        // Both endpoints are inclusive: a return on Monday blocks Monday.
        // Existing PayMongo holds remain blocking until their verified release.
        $overlapping = Rental::query()
            ->where('dress_id', $dress->id)
            ->whereIn('status', Rental::BLOCKING_STATUSES)
            ->where(function ($query) use ($startDate, $returnDate) {
                $query->where(function ($dates) use ($startDate, $returnDate) {
                    $dates->where('start_date', '<=', $returnDate)
                        ->where('return_date', '>=', $startDate);
                })->orWhere(function ($outstanding) use ($returnDate) {
                    // A physical item that is still out must never be allocated
                    // again just because its expected return date has passed.
                    $outstanding->whereIn('status', ['picked_up', 'ongoing', 'late'])
                        ->where('start_date', '<=', $returnDate);
                });
            });

        $units = DB::table('borrow_dress_units')->where('dress_id', $dress->id);

        // Backward compatibility: catalog variants without registered units
        // retain their previous single-reservation capacity.
        if (!(clone $units)->exists()) {
            $available = !(clone $overlapping)->exists();

            return ['available' => $available, 'remaining' => $available ? 1 : 0,
                'unit_id' => null, 'mode' => 'legacy'];
        }

        // Historical bookings have no assigned physical unit. Never assume
        // which real garment they occupy; conservatively block the variant.
        if ((clone $overlapping)->whereNull('dress_unit_id')->exists()) {
            return ['available' => false, 'remaining' => 0, 'unit_id' => null, 'mode' => 'legacy_hold'];
        }

        $occupiedIds = (clone $overlapping)->whereNotNull('dress_unit_id')
            ->select('dress_unit_id');
        $availableIds = (clone $units)
            ->where('is_active', true)->where('condition', 'ready')
            ->whereNotIn('id', $occupiedIds)
            ->orderBy('id')->pluck('id');

        return ['available' => $availableIds->isNotEmpty(), 'remaining' => $availableIds->count(),
            'unit_id' => $availableIds->isNotEmpty() ? (int) $availableIds->first() : null,
            'mode' => 'units'];
    }
}
