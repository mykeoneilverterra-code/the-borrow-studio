<?php

namespace App\Console\Commands;

use App\Models\Rental;
use App\Services\GoogleSheetsBookingSync;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Read-only by default. Re-syncs only after the explicit --sync flag. */
class AuditBorrowCalendar extends Command
{
    protected $signature = 'borrow:calendar-audit
        {--month= : Month YYYY-MM, defaults to this month in Asia/Manila}
        {--reference=* : Only sync specified booking references (repeat option)}
        {--sync : Send MySQL booking dates and status to Google Sheets}';
    protected $description = 'Inspect calendar booking records and optionally re-sync Google Sheets (never changes payment status)';

    public function handle(GoogleSheetsBookingSync $sheets): int
    {
        $month = $this->option('month') ?: now('Asia/Manila')->format('Y-m');
        if (!preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/', $month)) {
            $this->error('Month must be YYYY-MM.');
            return self::FAILURE;
        }
        $start = Carbon::createFromFormat('!Y-m-d', $month.'-01', 'Asia/Manila');
        $end = $start->copy()->endOfMonth();
        $references = array_values(array_filter((array)$this->option('reference')));
        $query = Rental::with('dress')->whereDate('start_date','<=',$end->toDateString())
            ->whereDate('return_date','>=',$start->toDateString());
        if ($references) $query->whereIn('reference', $references);

        $total = (clone $query)->count();
        $this->info("MySQL bookings overlapping {$month}: {$total}");
        $this->line('Google Sheets row count cannot be inferred locally. A missing Sheet row does NOT mean a booking is free.');
        $this->line('Expiry by timestamp alone does NOT release checkout holds. Use borrow:expire-unpaid first.');
        if ($total > 500) {
            $this->error('Over 500 records: narrow by --reference. No sync attempted.');
            return self::FAILURE;
        }
        if (!$total) return self::SUCCESS;
        $this->table(['Reference','Dress ID','Pickup YYYY-MM-DD','Return YYYY-MM-DD','Status','Paid verified'],
            (clone $query)->orderBy('start_date')->get()->map(fn($r) => [
                $r->reference, $r->dress_id, $r->start_date->format('Y-m-d'),
                $r->return_date->format('Y-m-d'), $r->status,
                $r->payment_status === 'paid' && $r->rental_paid_at ? 'YES' : 'NO',
            ])->all());

        if (!$this->option('sync')) {
            $this->warn('Preview only. To send the current MySQL records to Sheets, repeat with --sync.');
            return self::SUCCESS;
        }
        if (!$this->confirm('Sync ALL listed records to the appropriate pickup-month tabs? No MySQL data or payment status changes.', false)) {
            $this->warn('Cancelled; nothing synchronized.');
            return self::SUCCESS;
        }
        $success = 0; $failed = 0;
        $query->orderBy('id')->chunkById(20, function ($rentals) use ($sheets,&$success,&$failed) {
            foreach ($rentals as $r) {
                $ok = $sheets->sync($r);
                if ($ok) $success++; else {
                    $failed++;
                    $this->warn($r->reference.': sync not confirmed; refer to Laravel logs (do not share secrets).');
                }
            }
        });
        $this->info("Sheet synchronization results: {$success} successful; {$failed} unconfirmed.");
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
