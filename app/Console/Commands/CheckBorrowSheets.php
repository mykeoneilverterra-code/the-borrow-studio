<?php

namespace App\Console\Commands;

use App\Services\GoogleSheetsBookingSync;
use Illuminate\Console\Command;

class CheckBorrowSheets extends Command
{
    protected $signature = 'borrow:sheets-check';
    protected $description = 'Check Google Sheets access without writing any booking or printing credentials';

    public function handle(GoogleSheetsBookingSync $sheets): int
    {
        $result = $sheets->probe();
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return $result['success'] ? self::SUCCESS : self::FAILURE;
    }
}
