<?php

namespace App\Console\Commands;

use App\Models\Dress;
use App\Models\Rental;
use App\Services\GoogleSheetsBookingSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecordBorrowDeposit extends Command
{
    protected $signature = 'borrow:record-deposit {reference} {--confirm-received : I have independently verified actual receipt of the full deposit}';
    protected $description = 'Manually record verified refundable deposit receipt (test development tool)';

    public function handle(GoogleSheetsBookingSync $sheets): int
    {
        if (!app()->environment('local') || !config('paymongo.test_mode')) {
            $this->error('This temporary command is only available in local PayMongo test mode.');
            return self::FAILURE;
        }
        if (!$this->option('confirm-received')) {
            $this->error('No change made. Use --confirm-received ONLY after independently verifying deposit receipt.');
            return self::FAILURE;
        }
        $ref = (string) $this->argument('reference');
        $rental = Rental::where('reference', $ref)->first();
        if (!$rental) { $this->error('Rental not found.'); return self::FAILURE; }

        $success = DB::transaction(function () use ($rental) {
            Dress::whereKey($rental->dress_id)->lockForUpdate()->firstOrFail();
            $locked = Rental::whereKey($rental->id)->lockForUpdate()->firstOrFail();
            if ($locked->deposit_status === 'held') return true;
            if (!in_array($locked->status, ['reserved', 'confirmed'], true) ||
                $locked->payment_status !== 'paid' || !$locked->rental_paid_at ||
                (float) $locked->security_deposit !== (float) config('borrow_terms.security_deposit', 1000)) return false;
            $locked->update(['deposit_status' => 'held']);
            return true;
        }, 3);
        if (!$success) { $this->error('Rental fee must be verified paid and booking Reserved; deposit amount must match studio policy.'); return self::FAILURE; }
        $rental->refresh()->load('dress');
        $synced = $sheets->sync($rental);
        $this->info($synced ? 'Deposit marked Held in MySQL and Google Sheets.' : 'Deposit marked Held in MySQL; Google Sheets retry needed.');
        return self::SUCCESS;
    }
}
