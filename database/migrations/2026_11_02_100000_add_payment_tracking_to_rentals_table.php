<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nullable keeps legacy payment information UNKNOWN rather than inventing it.
        if (! Schema::hasColumn('rentals', 'payment_status')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->string('payment_status', 30)->nullable();
            });
        }

        if (! Schema::hasColumn('rentals', 'deposit_status')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->string('deposit_status', 30)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Deliberately non-destructive: don't erase actual payment tracking history.
    }
};
