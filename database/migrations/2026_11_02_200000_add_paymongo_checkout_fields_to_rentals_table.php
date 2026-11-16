<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rentals', function (Blueprint $table) {
            $table->string('paymongo_checkout_id')->nullable()->unique();
            $table->text('paymongo_checkout_url')->nullable();
            $table->string('paymongo_payment_id')->nullable()->unique();
            $table->string('paymongo_event_id')->nullable();
            $table->timestamp('payment_expires_at')->nullable()->index();
            $table->timestamp('rental_paid_at')->nullable();
        });
    }

    // Deliberate: rollback is non-destructive because these fields track money.
    public function down(): void {}
};
