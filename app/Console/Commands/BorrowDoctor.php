<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BorrowDoctor extends Command
{
    protected $signature = 'borrow:doctor';
    protected $description = 'Check booking schema, dress prices, and Google Sheets configuration without exposing secrets';

    public function handle(): int
    {
        $failed = false;

        try {
            $this->info('The Borrow Studio — local integration check');

            foreach (['dresses', 'rentals'] as $table) {
                if (! Schema::hasTable($table)) {
                    $this->error("MISSING TABLE: {$table}");
                    $failed = true;
                }
            }
            if (! Schema::hasTable('rentals') || ! Schema::hasTable('dresses')) {
                return self::FAILURE;
            }

            foreach (['dress_id', 'reference', 'customer_name', 'email', 'delivery_address',
                'phone', 'gcash_number', 'start_date', 'return_date', 'rental_total',
                'security_deposit', 'status', 'notes'] as $column) {
                if (! Schema::hasColumn('rentals', $column)) {
                    $this->error("MISSING rentals.{$column}");
                    $failed = true;
                }
            }

            $slugs = [
                'bella-s-m-beige', 'celeste-l-black', 'celeste-l-blue',
                'celeste-l-cream', 'celeste-l-pink', 'celeste-s-m-beige',
                'celeste-xl-cream', 'celeste-xl-white', 'dahlia-s-m-cream',
                'daphne-l-black', 'daphne-l-cream', 'eloise-s-m-cream',
                'eloise-xl-pink', 'gabbie-l-blue', 'gabbie-l-cream',
                'gabbie-s-m-blue', 'gabbie-s-m-cream', 'mariah-s-m-pink',
                'phoebe-l-blue',
            ];
            $found = DB::table('dresses')->whereIn('slug', $slugs)->count();
            $unpriced = DB::table('dresses')->whereIn('slug', $slugs)
                ->where(function ($q) {
                    $q->whereNull('rental_price')->orWhere('rental_price', '<=', 0)
                        ->orWhereNull('deposit')->orWhere('deposit', '<=', 0);
                })->count();
            $this->line("Studio dress records found: {$found} / 19");
            $this->line("Studio dresses with missing/zero fee or deposit: {$unpriced}");
            if ($found < 19) {
                $this->warn('Some expected dress variants are missing. Check earlier inventory seeding.');
            }
            if ($unpriced > 0) {
                $failed = true;
                $this->error('Some dresses still have a zero/blank price.');
            }

            $url = (string) config('google_sheets.webhook_url');
            $secret = (string) config('google_sheets.webhook_secret');
            if (str_starts_with($url, 'https://script.google.com/macros/s/')
                && str_ends_with($url, '/exec')
                && strlen($secret) >= 16
                && $secret !== 'your-private-secret') {
                $this->info('Google Sheets configuration: present (connectivity NOT tested)');
            } else {
                $this->warn('Google Sheets configuration: missing or placeholder URL/secret');
            }
            $this->info('Schema check complete. No customer data or secret has been printed.');
        } catch (\Throwable $e) {
            $this->error('Doctor could not finish: '.$e->getMessage());
            return self::FAILURE;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
