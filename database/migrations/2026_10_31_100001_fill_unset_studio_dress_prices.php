<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('dresses') || ! Schema::hasColumn('dresses', 'slug')) {
            throw new RuntimeException('Missing dresses inventory; run the original dress migrations first.');
        }

        // Only the 19 supplied inventory variants, and ONLY prices still unset (NULL/0).
        // This does not overwrite any manually customized nonzero rental rates.
        $slugs = [
            'bella-s-m-beige', 'celeste-l-black', 'celeste-l-blue',
            'celeste-l-cream', 'celeste-l-pink', 'celeste-s-m-beige',
            'celeste-xl-cream', 'celeste-xl-white', 'dahlia-s-m-cream',
            'daphne-l-black', 'daphne-l-cream', 'eloise-s-m-cream',
            'eloise-xl-pink', 'gabbie-l-blue', 'gabbie-l-cream',
            'gabbie-s-m-blue', 'gabbie-s-m-cream', 'mariah-s-m-pink',
            'phoebe-l-blue',
        ];

        DB::table('dresses')->whereIn('slug', $slugs)
            ->where(function ($query) {
                $query->whereNull('rental_price')->orWhere('rental_price', '<=', 0);
            })->update(['rental_price' => 500]);

        DB::table('dresses')->whereIn('slug', $slugs)
            ->where(function ($query) {
                $query->whereNull('deposit')->orWhere('deposit', '<=', 0);
            })->update(['deposit' => 1000]);
    }

    public function down(): void
    {
        // Do not erase established prices when rolling back a schema migration.
    }
};
