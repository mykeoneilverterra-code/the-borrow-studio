<?php

namespace App\Console\Commands;

use App\Models\Rental;
use App\Services\GoogleSheetsBookingSync;
use Illuminate\Console\Command;

class SyncBorrowBooking extends Command
{
    protected $signature = 'borrow:sync-booking {reference : Existing reservation reference, for example TBR-XXXX}';

    protected $description = 'Safely retry the Google Sheets sync for an existing saved rental';

    public function handle(GoogleSheetsBookingSync $sheets): int
    {
        $reference = strtoupper(trim((string) $this->argument('reference')));
        $rental = Rental::with('dress')->where('reference', $reference)->first();

        if (! $rental) {
            $this->error('No matching rental in MySQL. Check the booking reference.');
            return self::FAILURE;
        }

        $this->line('Found rental '.$reference.'.');
        $this->line('Pick-up month: '.$rental->start_date->format('F').' (check that monthly tab).');
        $this->line('Trying Google Sheets synchronization...');
        if ($sheets->sync($rental)) {
            $this->info('Google Sheets confirmed the record (new row or already exists).');
            return self::SUCCESS;
        }

        $this->error('Sync not confirmed. Review storage/logs/laravel.log and Apps Script > Executions.');
        return self::FAILURE;
    }
}
