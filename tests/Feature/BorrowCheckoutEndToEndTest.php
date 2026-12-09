<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BorrowCheckoutEndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_booking_availability_and_admin_offline_verification(): void
    {
        // Never contact a live Google Sheets webhook during this automated test.
        config()->set('google_sheets.webhook_url', '');
        config()->set('google_sheets.webhook_secret', '');
        Http::preventStrayRequests();

        $category = Category::create(['name' => 'Formal Dress', 'slug' => 'checkout-test-formal']);
        $dress = Dress::create([
            'category_id' => $category->id,
            'name' => 'Checkout Test Dress',
            'slug' => 'checkout-test-dress',
            'size' => 'S-M',
            'color' => 'Beige',
            'rental_price' => 500,
            'deposit' => 1000,
            'is_active' => true,
            'is_featured' => false,
        ]);

        $this->get(route('dresses.show', $dress->slug))
            ->assertOk()
            ->assertSee('tbs6-extra-days')
            ->assertSee('tbs-checkout-availability.js')
            ->assertSee('tbs-date-availability');

        $dates = ['start_date' => '2030-03-10', 'return_date' => '2030-03-13'];
        $this->getJson(route('dresses.availability', $dress->slug).'?'.http_build_query($dates))
            ->assertOk()->assertJsonPath('available', true);

        $this->post(route('booking.store'), array_merge($dates, [
            'dress_id' => $dress->id,
            'customer_name' => 'Checkout Flow Test',
            'delivery_address' => 'Test address',
            'phone' => '09123456789',
            'fulfillment_method' => 'delivery',
            'payment_preference' => 'cash',
            'accept_terms' => '1',
        ]))->assertRedirect();

        $rental = Rental::sole();
        $this->assertSame('pending', $rental->status);
        $this->assertSame('unpaid', $rental->payment_status);
        $this->assertSame('700.00', $rental->rental_total);
        $this->assertStringContainsString('Payment preference (unverified): Cash', $rental->notes);
        $this->assertStringContainsString('Preferred handover: Delivery / courier', $rental->notes);

        $this->getJson(route('dresses.availability', $dress->slug).'?'.http_build_query($dates))
            ->assertOk()->assertJsonPath('available', false);
        $this->post(route('booking.store'), array_merge($dates, [
            'dress_id' => $dress->id,
            'customer_name' => 'Double Booking Test',
            'delivery_address' => 'Test address',
            'phone' => '09123456789',
            'accept_terms' => '1',
        ]))->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('rentals', 1);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true, 'borrow_role' => 'owner', 'borrow_active' => true])->save();
        $this->actingAs($admin)->get(route('admin.rentals.index'))
            ->assertOk()->assertSee($rental->reference);
        $this->post(route('admin.rentals.review.approve', $rental))
            ->assertRedirect(route('admin.rentals.review', $rental));
        $this->assertSame('pending', $rental->fresh()->status);
        $this->assertSame('unpaid', $rental->fresh()->payment_status);
        $this->post(route('admin.rentals.review.pay', $rental), [
            'payment_method' => 'cash',
            'payment_reference' => 'QA-CASH-2030-001',
            'payment_amount' => 700,
            'confirmed_received' => '1',
        ])->assertRedirect();
        $this->assertSame('reserved', $rental->fresh()->status);
        $this->assertSame('paid', $rental->fresh()->payment_status);
    }
}
