<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach ([
            'deposit_received_at' => 'timestamp',
            'deposit_refunded_at' => 'timestamp',
            'deposit_payment_reference' => 'string',
            'deposit_refund_reference' => 'string',
        ] as $column => $type) {
            if (!Schema::hasColumn('rentals', $column)) {
                Schema::table('rentals', function (Blueprint $table) use ($column, $type) {
                    if ($type === 'timestamp') {
                        $table->timestamp($column)->nullable();
                    } else {
                        $table->string($column, 160)->nullable();
                    }
                });
            }
        }
    }

    public function down(): void {}
};
