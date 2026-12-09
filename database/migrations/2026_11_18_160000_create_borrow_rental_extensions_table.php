<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('borrow_rental_extensions')) {
            Schema::create('borrow_rental_extensions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rental_id')->constrained('rentals')->restrictOnDelete();
                $table->date('original_return_date');
                $table->date('requested_return_date');
                $table->unsignedSmallInteger('extra_days');
                $table->decimal('extra_fee', 10, 2);
                $table->string('status', 16)->default('pending');
                $table->string('payment_reference', 160)->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('review_note')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'created_at']);
                $table->index(['rental_id', 'status']);
            });
        }
    }

    // Preserve financial evidence and rental history; do not delete on rollback.
    public function down(): void {}
};
