<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('rentals', 'gcash_number')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->string('gcash_number', 40)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Intentional no-op: preserve customer data.
    }
};
