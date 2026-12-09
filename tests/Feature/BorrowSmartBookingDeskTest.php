<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BorrowSmartBookingDeskTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'owner'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'borrow_active' => true, 'borrow_role' => $role])->save();
        return $user;
    }

    private function requestBooking(): Rental
    {
        $category = Category::create(['name' => 'Formals', 'slug' => 'formals']);
        $dress = Dress::create([
            'category_id' => $category->id, 'name' => 'Bella Beige', 'slug' => 'bella-beige-test',
            'size' => 'S-M', 'color' => 'Beige', 'rental_price' => 500, 'deposit' => 1000,
            'is_active' => true, 'is_featured' => false,
        ]);
        return Rental::create([
            'dress_id' => $dress->id, 'reference' => 'TBR-SMARTTEST01',
            'customer_name' => 'Customer One', 'phone' => '09123456789',
            'delivery_address' => 'Sample Address',
            'start_date' => '2031-05-10', 'return_date' => '2031-05-12',
            'rental_total' => 500, 'security_deposit' => 1000,
            'status' => 'pending', 'payment_status' => 'unpaid',
            'deposit_status' => 'not_collected',
        ]);
    }

    public function test_new_reservations_open_in_smart_booking_inbox(): void
    {
        $rental = $this->requestBooking();
        $this->actingAs($this->admin())->get(route('admin.rentals.index'))
            ->assertOk()->assertSee('Smart Booking Desk')->assertSee($rental->reference)
            ->assertSee('Needs review');
        $this->get(route('admin.rentals.review', $rental))
            ->assertOk()->assertSee('Approve request')->assertSee('Confirm payment received');
    }

    public function test_review_approval_never_changes_payment_or_rental_status(): void
    {
        $rental = $this->requestBooking();
        $this->actingAs($this->admin())->post(route('admin.rentals.review.approve', $rental))
            ->assertRedirect(route('admin.rentals.review', $rental));
        $this->assertSame('pending', $rental->fresh()->status);
        $this->assertSame('unpaid', $rental->fresh()->payment_status);
        $this->assertNull($rental->fresh()->rental_paid_at);
        $this->assertSame(1, DB::table('borrow_admin_audit_logs')
            ->where('rental_id', $rental->id)->where('action', 'offline_request_review_approved')->count());
        $this->post(route('admin.rentals.review.approve', $rental))->assertRedirect();
        $this->assertSame(1, DB::table('borrow_admin_audit_logs')
            ->where('rental_id', $rental->id)->where('action', 'offline_request_review_approved')->count());
    }

    public function test_unreviewed_request_cannot_be_marked_paid_from_smart_desk(): void
    {
        $rental = $this->requestBooking();
        $this->actingAs($this->admin())->post(route('admin.rentals.review.pay', $rental), [
            'payment_reference' => 'not-a-verified-transfer',
            'payment_amount' => 500, 'confirmed_received' => '1',
        ])->assertSessionHasErrors('booking');
        $this->assertSame('unpaid', $rental->fresh()->payment_status);
        $this->assertNull($rental->fresh()->rental_paid_at);
    }

    public function test_staff_can_view_but_cannot_approve_or_verify_payment(): void
    {
        $rental = $this->requestBooking();
        $this->actingAs($this->admin('staff'))
            ->get(route('admin.rentals.review', $rental))->assertOk();
        $this->post(route('admin.rentals.review.approve', $rental))->assertForbidden();
        $this->post(route('admin.rentals.review.pay', $rental), [
            'payment_reference' => 'fake-payment', 'payment_amount' => 500,
            'confirmed_received' => '1',
        ])->assertForbidden();
        $this->assertSame('unpaid', $rental->fresh()->payment_status);
    }

    public function test_overlapping_legacy_dress_hold_prevents_review_approval(): void
    {
        $rental = $this->requestBooking();
        Rental::create([
            'dress_id' => $rental->dress_id, 'reference' => 'TBR-SMARTTEST02',
            'customer_name' => 'Customer Two', 'phone' => '09987654321',
            'delivery_address' => 'Another Address',
            'start_date' => '2031-05-11', 'return_date' => '2031-05-13',
            'rental_total' => 500, 'security_deposit' => 1000,
            'status' => 'reserved', 'payment_status' => 'paid',
            'rental_paid_at' => now(), 'deposit_status' => 'not_collected',
        ]);
        $this->actingAs($this->admin())->post(route('admin.rentals.review.approve', $rental))
            ->assertSessionHasErrors('booking');
        $this->assertSame(0, DB::table('borrow_admin_audit_logs')
            ->where('rental_id', $rental->id)->where('action', 'offline_request_review_approved')->count());
    }

    public function test_public_visitors_cannot_open_booking_desk(): void
    {
        $this->get(route('admin.rentals.index'))->assertRedirect(route('admin.login'));
    }
}
