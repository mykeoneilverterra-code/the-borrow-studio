<?php

namespace App\Console\Commands;

use App\Models\Dress;
use App\Models\Rental;
use App\Services\PayMongoCheckout;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExpireUnpaidBorrowBookings extends Command
{
    protected $signature = 'borrow:expire-unpaid';
    protected $description = 'Close expired PayMongo test checkouts before releasing dress holds';

    public function handle(PayMongoCheckout $paymongo): int
    {
        Rental::query()->where('status', 'pending_payment')
            ->where('payment_expires_at', '<=', now())
            ->orderBy('id')->chunkById(25, function ($rentals) use ($paymongo) {
                foreach ($rentals as $rental) {
                    if (!$rental->paymongo_checkout_id) {
                        // Unknown provider state; do not release without review.
                        $this->warn($rental->reference.' needs checkout setup review.');
                        continue;
                    }
                    try {
                        if (!$paymongo->expire($rental->paymongo_checkout_id)) {
                            $this->warn($rental->reference.' still payable or processing; hold retained.');
                            continue;
                        }
                        DB::transaction(function () use ($rental) {
                            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
                            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
                            if ($locked->status === 'pending_payment' && !$locked->rental_paid_at) {
                                $locked->update(['status' => 'payment_expired']);
                            }
                        }, 3);
                        $this->info('Expired '.$rental->reference);
                    } catch (Throwable $e) {
                        Log::warning('PayMongo checkout expiry failed', [
                            'booking_reference' => $rental->reference,
                            'error_type' => get_class($e),
                        ]);
                        $this->warn('Could not safely expire '.$rental->reference.'; hold retained.');
                    }
                }
            });
        return self::SUCCESS;
    }
}
