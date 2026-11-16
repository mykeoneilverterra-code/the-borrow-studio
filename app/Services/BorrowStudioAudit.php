<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class BorrowStudioAudit
{
    public static function write(int $userId, string $action, ?int $rentalId = null,
        ?string $reference = null, ?string $before = null, ?string $after = null,
        ?string $external = null, ?string $note = null): void
    {
        DB::table('borrow_admin_audit_logs')->insert([
            'admin_user_id' => $userId,
            'rental_id' => $rentalId,
            'booking_reference' => $reference,
            'action' => $action,
            'before_value' => $before,
            'after_value' => $after,
            'external_reference' => $external,
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
