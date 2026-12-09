<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Nullable deliberately: never auto-assign / rewrite historical bookings.
        if (!Schema::hasColumn('rentals', 'dress_unit_id')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->foreignId('dress_unit_id')->nullable()
                    ->constrained('borrow_dress_units')->restrictOnDelete();
                $table->index(['dress_unit_id', 'status', 'start_date', 'return_date'], 'rentals_unit_dates_idx');
            });
        }
    }

    // Keep booked-unit history on rollback. Restore from a backup rather than
    // silently erasing the assignment of garments to reservations.
    public function down(): void {}
};
