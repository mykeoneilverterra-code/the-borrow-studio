<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'borrow_role')) $table->string('borrow_role', 16)->nullable();
            if (!Schema::hasColumn('users', 'borrow_active')) $table->boolean('borrow_active')->default(true);
        });
        // The earliest existing administrator becomes owner. Others become staff.
        // No new administrator is created or granted access by this migration.
        $admins = DB::table('users')->where('is_admin', true)->orderBy('id')->pluck('id');
        foreach ($admins as $index => $id) {
            DB::table('users')->where('id', $id)->whereNull('borrow_role')->update([
                'borrow_role' => $index === 0 ? 'owner' : 'staff',
            ]);
        }
        if (!Schema::hasTable('borrow_dress_units')) {
            Schema::create('borrow_dress_units', function (Blueprint $table) {
                $table->id();
                $table->foreignId('dress_id')->constrained('dresses')->restrictOnDelete();
                $table->string('unit_code', 64)->unique();
                $table->string('condition', 24)->default('ready');
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['dress_id', 'is_active']);
            });
        }
        if (!Schema::hasTable('borrow_fulfillments')) {
            Schema::create('borrow_fulfillments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rental_id')->unique()->constrained('rentals')->restrictOnDelete();
                $table->string('method', 20)->default('delivery');
                $table->string('courier', 120)->nullable();
                $table->string('tracking_number', 120)->nullable();
                $table->timestamp('dispatched_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('returned_at')->nullable();
                $table->string('return_condition', 24)->nullable();
                $table->text('return_notes')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('borrow_studio_settings')) {
            Schema::create('borrow_studio_settings', function (Blueprint $table) {
                $table->string('key', 80)->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('borrow_sync_attempts')) {
            Schema::create('borrow_sync_attempts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rental_id')->constrained('rentals')->restrictOnDelete();
                $table->boolean('succeeded');
                $table->string('initiator', 24)->default('admin');
                $table->timestamps();
                $table->index(['succeeded', 'created_at']);
            });
        }
    }
    // Financial / audit / staff data deliberately retained on rollback.
    public function down(): void {}
};
