<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BorrowSmartFinishRentalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('google_sheets.webhook_url', '');
        config()->set('google_sheets.webhook_secret', '');
    }

    private function admin(string $role = 'owner'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'borrow_active' => true, 'borrow_role' => $role])->save();
        return $user;
    }

    private function rental(array $changes = []): Rental
    {
        $category = Category::create(['name' => 'Finish Test', 'slug' => 'finish-test']);
        $dress = Dress::create([
            'category_id' => $category->id,
            'name' => 'Test Blue Dress', 'slug' => 'test-blue-finish',
            'size' => 'M', 'color' => 'Blue', 'rental_price' => 500,
            'deposit' => 1000, 'is_active' => true, 'is_featured' => false,
        ]);
        $rental = Rental::create(array_replace([
            'dress_id' => $dress->id, 'reference' => 'TBR-FINISH-TEST-001',
            'customer_name' => 'Sample Renter', 'email' => null,
            'phone' => '09123456789', 'gcash_number' => '09123456789',
            'delivery_address' => 'Test address',
            'start_date' => now('Asia/Manila')->addDays(5)->toDateString(),
            'return_date' => now('Asia/Manila')->addDays(7)->toDateString(),
            'rental_total' => 500, 'security_deposit' => 1000,
            'status' => 'reserved', 'payment_status' => 'paid',
            'rental_paid_at' => now(), 'deposit_status' => 'held',
        ], $changes));
        // Financial audit timestamps are intentionally not mass-assignable.
        $rental->forceFill([
            'deposit_received_at' => $changes['deposit_received_at'] ?? now(),
            'deposit_refunded_at' => $changes['deposit_refunded_at'] ?? null,
        ])->save();
        return $rental->fresh();
    }

    public function test_paid_and_deposit_held_booking_has_handover_in_the_smart_desk(): void
    {
        $rental = $this->rental();
        $this->actingAs($this->admin())->get(route('admin.rentals.review', $rental))
            ->assertOk()->assertSee('Record handover')->assertSee('Courier delivery only')->assertDontSee('Customer pickup');
    }

    public function test_ongoing_rental_has_return_and_inspection_form(): void
    {
        $rental = $this->rental(['status' => 'ongoing']);
        $this->actingAs($this->admin())->get(route('admin.rentals.review', $rental))
            ->assertOk()->assertSee('Record return')->assertSee('return_condition');
    }

    public function test_returned_and_held_rental_has_refund_form_without_auto_refunding(): void
    {
        $rental = $this->rental(['status' => 'returned']);
        DB::table('borrow_fulfillments')->insert([
            'rental_id' => $rental->id, 'method' => 'pickup',
            'returned_at' => now(), 'return_condition' => 'ready',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->admin())->get(route('admin.rentals.review', $rental))
            ->assertOk()->assertSee('Record completed refund')->assertSee('refund_method');
        $this->assertSame('held', $rental->fresh()->deposit_status);
    }

    public function test_returned_with_held_deposit_remains_open_and_in_refunds_due(): void
    {
        $rental = $this->rental(['status' => 'returned']);
        $this->actingAs($this->admin())->get(route('admin.rentals.index', ['queue' => 'open']))
            ->assertOk()->assertSee($rental->reference)->assertSee('Refund deposit');
        $this->get(route('admin.rentals.index', ['queue' => 'needs_refund']))
            ->assertOk()->assertSee($rental->reference);
        $this->get(route('admin.rentals.index', ['queue' => 'completed']))
            ->assertOk()->assertDontSee($rental->reference);
    }

    public function test_refund_cannot_be_recorded_before_return_or_without_confirmation(): void
    {
        $rental = $this->rental(['status' => 'ongoing']);
        $this->actingAs($this->admin())
            ->post(route('admin.rentals.deposit.refund', $rental), [
                'refund_method' => 'cash', 'confirmed_refunded' => '1',
                'from_smart_booking' => '1',
            ])->assertSessionHasErrors('refund_reference');
        $this->assertSame('held', $rental->fresh()->deposit_status);

        $rental->forceFill(['status' => 'returned'])->save();
        $this->post(route('admin.rentals.deposit.refund', $rental), [
            'refund_method' => 'cash', 'from_smart_booking' => '1',
        ])->assertSessionHasErrors('confirmed_refunded');
        $this->assertSame('held', $rental->fresh()->deposit_status);
    }

    public function test_verified_cash_refund_closes_deposit_with_an_internal_receipt(): void
    {
        $rental = $this->rental(['status' => 'returned']);
        DB::table('borrow_fulfillments')->insert([
            'rental_id' => $rental->id, 'method' => 'pickup',
            'returned_at' => now(), 'return_condition' => 'ready',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->admin())
            ->post(route('admin.rentals.deposit.refund', $rental), [
                'refund_method' => 'cash', 'confirmed_refunded' => '1',
                'from_smart_booking' => '1',
            ])->assertRedirect(route('admin.rentals.review', $rental));
        $this->assertSame('refunded', $rental->fresh()->deposit_status);
        $this->assertDatabaseHas('borrow_admin_audit_logs', [
            'rental_id' => $rental->id, 'action' => 'deposit_refunded',
            'external_reference' => 'CASH-REF-'.$rental->reference.'-'.$rental->id,
        ]);
    }

    public function test_staff_cannot_record_deposit_refund(): void
    {
        $rental = $this->rental(['status' => 'returned']);
        $this->actingAs($this->admin('staff'))
            ->post(route('admin.rentals.deposit.refund', $rental), [
                'refund_method' => 'cash', 'confirmed_refunded' => '1',
            ])->assertForbidden();
        $this->assertSame('held', $rental->fresh()->deposit_status);
    }
}
