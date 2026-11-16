<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('rentals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dress_id')->constrained()->restrictOnDelete();
            $table->string('reference')->unique();
            $table->string('customer_name');
            $table->string('email');
            $table->string('phone', 40);
            $table->date('start_date');
            $table->date('return_date');
            $table->decimal('rental_total', 9, 2);
            $table->string('status', 30)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['dress_id', 'status', 'start_date', 'return_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rentals');
    }
};
