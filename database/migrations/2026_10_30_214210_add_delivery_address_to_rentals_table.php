
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The earlier 2026_10_30_000001 migration may already create this field.
        if (! Schema::hasColumn('rentals', 'delivery_address')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->text('delivery_address')
                    ->nullable()
                    ->after('email');
            });
        }
    }

    public function down(): void
    {
        // The earlier migration also creates this column. Do not drop
        // customer delivery addresses when rolling back this migration.
    }
};
