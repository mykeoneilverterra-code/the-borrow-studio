<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Safe if an earlier manual migration already created one of these columns.
        if (! Schema::hasColumn('rentals', 'delivery_address')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->text('delivery_address')->nullable();
            });
        }

        if (! Schema::hasColumn('rentals', 'security_deposit')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->decimal('security_deposit', 9, 2)->nullable();
            });
        }

        // The original Laravel starter required email. New bookings use a delivery address.
        if (Schema::hasColumn('rentals', 'email')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->string('email')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Intentional no-op: keep customers' address and deposit history on rollback.
    }
};
