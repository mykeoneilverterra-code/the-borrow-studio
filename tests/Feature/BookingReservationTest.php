<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BookingReservationTest extends TestCase
{
    use RefreshDatabase;

    private Dress $dress;

    protected function setUp(): void
    {
        parent::setUp();
        // No PayMongo account or credentials during the offline reservation phase.
        config()->set('paymongo.test_mode', false);
        config()->set('paymongo.secret_key', '');
        config()->set('paymongo.webhook_secret', '');
        config()->set('google_sheets.webhook_url', '');
        config()->set('google_sheets.webhook_secret', '');
        Http::preventStrayRequests();

        $category = Category::create(['name' => 'Test Formal', 'slug' => 'test-formal']);
        $this->dress = Dress::create([
            'category_id' => $category->id,
            'name' => 'Celeste Black', 'slug' => 'test-celeste-black',
            'size' => 'L', 'color' => 'Black', 'rental_price' => 500,
            'deposit' => 1000, 'is_active' => true, 'is_featured' => false,
        ]);
    }

    private function booking(array $changes = []): array
    {
        return array_replace([
            'dress_id' => $this->dress->id,
            'customer_name' => 'Test Customer',
            'delivery_address' => 'Sample Test Address',
            'phone' => '09123456789',
            'accept_terms' => '1',
            'start_date' => '2030-01-05', 'return_date' => '2030-01-07',
        ], $changes);
    }

    private function owner(string $role = 'owner'): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'is_admin' => true, 'borrow_role' => $role, 'borrow_active' => true,
        ])->save();
        return $user;
    }

    private function verifyPayment(Rental $rental, array $changes = []): array
    {
        return array_replace([
            'payment_reference' => 'RECEIPT-2030-0001',
            'payment_amount' => (float) $rental->rental_total,
            'confirmed_received' => '1',
        ], $changes);
    }

    public function test_booking_without_paymongo_saves_pending_unpaid_request(): void
    {
        $response = $this->post(route('booking.store'), $this->booking());
        $response->assertRedirect();
        $rental = Rental::sole();
        $this->assertSame('pending', $rental->status);
        $this->assertSame('unpaid', $rental->payment_status);
        $this->assertNull($rental->paymongo_checkout_id);
        $this->assertNull($rental->payment_expires_at);
        $this->assertNull($rental->rental_paid_at);
        $this->assertSame('500.00', $rental->rental_total);
        $this->assertSame('1000.00', $rental->security_deposit);
        // Customer gets an authenticated-by-signature status link, not checkout.
        $url = $response->headers->get('Location');
        $this->assertStringContainsString('/booking/payment/', $url);
        $this->assertStringContainsString('signature=', $url);
        $this->get($url)->assertOk()->assertSee('Reservation request');
    }

    public function test_checkout_preferences_are_saved_without_marking_payment_received(): void
    {
        $this->post(route('booking.store'), $this->booking([
            'fulfillment_method' => 'delivery',
            'payment_preference' => 'cash',
            'notes' => 'Please confirm the courier delivery schedule.',
        ]))->assertRedirect();

        $rental = Rental::sole();
        $this->assertSame('pending', $rental->status);
        $this->assertSame('unpaid', $rental->payment_status);
        $this->assertNull($rental->rental_paid_at);
        $this->assertStringContainsString('Preferred handover: Delivery / courier', $rental->notes);
        $this->assertStringContainsString('Payment preference (unverified): Cash', $rental->notes);
        $this->assertStringContainsString('Please confirm the courier delivery schedule.', $rental->notes);
    }

    public function test_studio_pickup_is_not_offered_and_cannot_be_submitted(): void
    {
        $this->get(route('dresses.show', $this->dress->slug))
            ->assertOk()->assertSee('Courier delivery')->assertDontSee('Studio pickup');
        $this->post(route('booking.store'), $this->booking([
            'fulfillment_method' => 'pickup',
        ]))->assertSessionHasErrors('fulfillment_method');
        $this->assertDatabaseCount('rentals', 0);
    }

    public function test_omitting_fulfillment_method_defaults_to_courier(): void
    {
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $this->assertStringContainsString('Preferred handover: Delivery / courier', Rental::sole()->notes);
    }

    public function test_invalid_checkout_preference_is_rejected(): void
    {
        $this->post(route('booking.store'), $this->booking([
            'payment_preference' => 'pay_now_fake_gateway',
        ]))->assertSessionHasErrors('payment_preference');
        $this->assertDatabaseCount('rentals', 0);
    }

    public function test_pending_request_blocks_overlapping_inventory_dates(): void
    {
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $this->post(route('booking.store'), $this->booking([
            'start_date' => '2030-01-07', 'return_date' => '2030-01-09',
        ]))->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('rentals', 1);
    }

    public function test_extended_rental_price_is_computed_on_server(): void
    {
        $this->post(route('booking.store'), $this->booking([
            'return_date' => '2030-01-09',
        ]))->assertRedirect();
        $rental = Rental::sole();
        $this->assertSame('900.00', $rental->rental_total);
        $this->assertSame('pending', $rental->status);
    }

    public function test_rental_shorter_than_three_days_is_rejected_by_server(): void
    {
        $this->post(route('booking.store'), $this->booking(['return_date' => '2030-01-06']))
            ->assertSessionHasErrors('return_date');
        $this->assertDatabaseCount('rentals', 0);
    }

    public function test_missing_terms_does_not_save_request(): void
    {
        $this->post(route('booking.store'), $this->booking(['accept_terms' => '']))
            ->assertSessionHasErrors('accept_terms');
        $this->assertDatabaseCount('rentals', 0);
    }

    public function test_only_owner_or_manager_can_record_actual_full_offline_payment(): void
    {
        $this->post(route('booking.store'), $this->booking());
        $rental = Rental::sole();
        $url = route('admin.rentals.payment.verify', $rental);
        $this->post($url, $this->verifyPayment($rental))->assertRedirect(route('admin.login'));
        $this->actingAs($this->owner('staff'))
            ->post($url, $this->verifyPayment($rental))->assertForbidden();
        $this->actingAs($this->owner('manager'))
            ->post($url, $this->verifyPayment($rental))->assertRedirect();
        $rental->refresh();
        $this->assertSame('reserved', $rental->status);
        $this->assertSame('paid', $rental->payment_status);
        $this->assertNotNull($rental->rental_paid_at);
        $this->assertSame('not_collected', $rental->deposit_status);
        $this->assertDatabaseHas('borrow_admin_audit_logs', [
            'rental_id' => $rental->id,
            'action' => 'rental_fee_received_offline',
            'external_reference' => 'RECEIPT-2030-0001',
        ]);
    }

    public function test_wrong_amount_or_unverified_checkbox_does_not_mark_paid(): void
    {
        $this->post(route('booking.store'), $this->booking());
        $rental = Rental::sole();
        $url = route('admin.rentals.payment.verify', $rental);
        $this->actingAs($this->owner());
        $this->post($url, $this->verifyPayment($rental, ['payment_amount' => 100]))
            ->assertSessionHasErrors('payment_amount');
        $this->post($url, $this->verifyPayment($rental, ['confirmed_received' => '']))
            ->assertSessionHasErrors('confirmed_received');
        $this->assertSame('unpaid', $rental->fresh()->payment_status);
    }

    public function test_cannot_verify_same_payment_twice(): void
    {
        $this->post(route('booking.store'), $this->booking());
        $rental = Rental::sole();
        $url = route('admin.rentals.payment.verify', $rental);
        $this->actingAs($this->owner());
        $this->post($url, $this->verifyPayment($rental))->assertRedirect();
        $this->post($url, $this->verifyPayment($rental))->assertSessionHasErrors('payment_reference');
        $this->assertDatabaseCount('borrow_admin_audit_logs', 1);
    }

    public function test_legacy_paymongo_checkout_cannot_be_marked_paid_with_manual_action(): void
    {
        $this->post(route('booking.store'), $this->booking());
        $rental = Rental::sole();
        $rental->forceFill(['status' => 'pending_payment', 'paymongo_checkout_id' => 'legacy-session'])->save();
        $this->actingAs($this->owner())->post(route('admin.rentals.payment.verify', $rental),
            $this->verifyPayment($rental))->assertSessionHasErrors('payment_reference');
        $this->assertSame('unpaid', $rental->fresh()->payment_status);
    }

    public function test_unsigned_webhook_does_not_confirm_offline_booking(): void
    {
        $this->post(route('booking.store'), $this->booking());
        $this->postJson(route('webhooks.paymongo'), ['data' => ['type' => 'event']])->assertUnauthorized();
        $this->assertSame('pending', Rental::sole()->status);
    }
}
