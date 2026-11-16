<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('borrow_admin_audit_logs')) {
            Schema::create('borrow_admin_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_user_id');
                $table->unsignedBigInteger('rental_id')->nullable();
                $table->string('booking_reference', 64)->nullable();
                $table->string('action', 80);
                $table->string('before_value', 120)->nullable();
                $table->string('after_value', 120)->nullable();
                $table->string('external_reference', 160)->nullable();
                $table->text('note')->nullable();
                $table->timestamps();
                $table->index(['rental_id', 'created_at']);
            });
        }
    }

    // Financial audit logs must not be removed by an ordinary rollback.
    public function down(): void {}
};
