<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('rentals')) {
            throw new RuntimeException('Missing rentals table. Check the original create_rentals_table migration.');
        }

        // This NEW migration runs even if earlier migration filenames already show "Ran".
        // It repairs the partial schema without dropping any tables or booking records.
        if (! Schema::hasColumn('rentals', 'delivery_address')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->text('delivery_address')->nullable();
            });
        }

        if (! Schema::hasColumn('rentals', 'gcash_number')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->string('gcash_number', 40)->nullable();
            });
        }

        if (! Schema::hasColumn('rentals', 'security_deposit')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->decimal('security_deposit', 9, 2)->nullable();
            });
        }

        if (Schema::hasColumn('rentals', 'email')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->string('email')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Preserve real booking information, including on rollback.
    }
};
