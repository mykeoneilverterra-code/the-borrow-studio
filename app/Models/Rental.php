<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rental extends Model
{
    public const BLOCKING_STATUSES = [
        'pending', 'pending_payment', 'reserved', 'confirmed', 'picked_up', 'ongoing', 'late',
        // 'payment_review' deliberately remains a hold for ambiguous provider responses.
        'payment_review',
    ];
    public const STATUSES = [
        'pending', 'pending_payment', 'payment_review', 'payment_expired',
        'reserved', 'confirmed', 'picked_up', 'ongoing', 'returned', 'late', 'cancelled',
    ];
    public const PAYMENT_STATUSES = ['unpaid', 'partial', 'paid'];
    public const DEPOSIT_STATUSES = ['not_collected', 'held', 'partially_refunded', 'refunded'];

    protected $fillable = [
        'dress_id', 'dress_unit_id', 'reference', 'customer_name', 'email', 'phone', 'delivery_address',
        'gcash_number', 'start_date', 'return_date', 'rental_total', 'security_deposit',
        'status', 'payment_status', 'deposit_status', 'notes', 'paymongo_checkout_id',
        'paymongo_checkout_url', 'paymongo_payment_id', 'paymongo_event_id',
        'payment_expires_at', 'rental_paid_at',
    ];
    protected $casts = [
        'start_date' => 'date', 'return_date' => 'date',
        'rental_total' => 'decimal:2', 'security_deposit' => 'decimal:2',
        'payment_expires_at' => 'datetime', 'rental_paid_at' => 'datetime',
    ];

    /** Human-facing labels. Database status codes and permissions stay unchanged. */
    public function operationalStatusLabel(?string $recordedHandoverMethod = null): string
    {
        return match ($this->status) {
            'picked_up' => match ($recordedHandoverMethod) {
                'delivery' => 'Dispatched to courier',
                'pickup' => 'Collected (legacy)',
                default => 'Dress released',
            },
            'ongoing' => 'Delivered / ongoing',
            'pending_payment' => 'Awaiting payment',
            'payment_review' => 'Payment under review',
            'payment_expired' => 'Payment expired',
            default => ucwords(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function depositStatusLabel(): string
    {
        return match ($this->deposit_status) {
            'not_collected' => 'Not collected',
            'held' => 'Received / held',
            'partially_refunded' => 'Partially refunded',
            'refunded' => 'Fully refunded',
            default => 'Needs review',
        };
    }

    public function dress(): BelongsTo { return $this->belongsTo(Dress::class); }

    public function dressUnit(): BelongsTo
    {
        return $this->belongsTo(DressUnit::class, 'dress_unit_id');
    }
}
