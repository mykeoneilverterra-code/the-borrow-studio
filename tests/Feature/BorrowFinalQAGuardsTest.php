<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Regression coverage for the consolidated final QA fixes. */
class BorrowFinalQAGuardsTest extends TestCase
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

    private function booking(string $status = 'reserved'): Rental
    {
        $category = Category::create(['name' => 'Final QA Formals', 'slug' => 'final-qa-formals']);
        $dress = Dress::create([
            'category_id' => $category->id,
            'name' => 'Final QA Gown', 'slug' => 'final-qa-gown',
            'size' => 'M', 'color' => 'Cream', 'rental_price' => 500,
            'deposit' => 1000, 'is_active' => true, 'is_featured' => false,
        ]);
        $rental = Rental::create([
            'dress_id' => $dress->id, 'reference' => 'TBR-FINAL-QA-01',
            'customer_name' => 'QA Customer', 'phone' => '09123456789',
            'delivery_address' => 'QA address',
            'start_date' => now('Asia/Manila')->addDays(3)->toDateString(),
            'return_date' => now('Asia/Manila')->addDays(5)->toDateString(),
            'rental_total' => 500, 'security_deposit' => 1000,
            'status' => $status, 'payment_status' => 'paid', 'deposit_status' => 'held',
            'rental_paid_at' => now(),
        ]);
        $rental->forceFill(['deposit_received_at' => now()])->save();
        return $rental->fresh();
    }

    private function physicalUnit(Rental $rental, string $code = 'TBS-QA-01'): int
    {
        return DB::table('borrow_dress_units')->insertGetId([
            'dress_id' => $rental->dress_id, 'unit_code' => $code,
            'condition' => 'ready', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_legacy_paid_booking_must_assign_registered_unit_before_release(): void
    {
        $rental = $this->booking();
        $unit = $this->physicalUnit($rental);
        $this->actingAs($this->admin());

        $this->post(route('admin.studio.fulfillment.dispatch', $rental), [
            'method' => 'delivery', 'confirm_release' => '1',
        ])->assertSessionHasErrors('release');
        $this->assertSame('reserved', $rental->fresh()->status);

        $this->get(route('admin.rentals.review', $rental))
            ->assertOk()->assertSee('Assign physical unit')->assertSee('TBS-QA-01');
        $this->post(route('admin.rentals.review.assign-unit', $rental), [
            'unit_id' => $unit,
        ])->assertRedirect(route('admin.rentals.review', $rental));
        $this->assertSame($unit, (int) $rental->fresh()->dress_unit_id);
        $this->assertDatabaseHas('borrow_admin_audit_logs', [
            'rental_id' => $rental->id, 'action' => 'physical_unit_assigned',
        ]);
        $this->post(route('admin.studio.fulfillment.dispatch', $rental), [
            'method' => 'delivery', 'confirm_release' => '1',
        ])->assertRedirect();
        $this->assertSame('picked_up', $rental->fresh()->status);
    }

    public function test_staff_cannot_assign_a_physical_dress_unit(): void
    {
        $rental = $this->booking();
        $unit = $this->physicalUnit($rental);
        $this->actingAs($this->admin('staff'))->post(
            route('admin.rentals.review.assign-unit', $rental), ['unit_id' => $unit]
        )->assertForbidden();
        $this->assertNull($rental->fresh()->dress_unit_id);
    }

    public function test_return_requires_documented_inspection_before_refund(): void
    {
        $rental = $this->booking('returned');
        $this->actingAs($this->admin());
        $this->post(route('admin.rentals.deposit.refund', $rental), [
            'refund_method' => 'cash', 'confirmed_refunded' => '1',
        ])->assertSessionHasErrors('confirmed_legacy_inspection');
        $this->assertSame('held', $rental->fresh()->deposit_status);

        DB::table('borrow_fulfillments')->insert([
            'rental_id' => $rental->id, 'method' => 'pickup', 'returned_at' => now(),
            'return_condition' => 'repair', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->post(route('admin.rentals.deposit.refund', $rental), [
            'refund_method' => 'cash', 'confirmed_refunded' => '1',
        ])->assertSessionHasErrors('confirmed_condition_reviewed');
        $this->assertSame('held', $rental->fresh()->deposit_status);

        $this->post(route('admin.rentals.deposit.refund', $rental), [
            'refund_method' => 'cash', 'confirmed_refunded' => '1',
            'confirmed_condition_reviewed' => '1',
        ])->assertRedirect(route('admin.rentals.show', $rental));
        $this->assertSame('refunded', $rental->fresh()->deposit_status);
    }

    public function test_extension_accepts_actual_cash_payment_without_external_reference(): void
    {
        $rental = $this->booking();
        $date = $rental->return_date->copy()->addDay()->toDateString();
        $id = DB::table('borrow_rental_extensions')->insertGetId([
            'rental_id' => $rental->id,
            'original_return_date' => $rental->return_date->toDateString(),
            'requested_return_date' => $date,
            'extra_days' => 1, 'extra_fee' => 200, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->admin())->post(
            route('admin.studio.extensions.approve', $id), [
                'payment_method' => 'cash', 'payment_amount' => '200',
                'confirmed_received' => '1',
            ]
        )->assertRedirect();
        $this->assertSame($date, $rental->fresh()->return_date->toDateString());
        $this->assertSame('700.00', $rental->fresh()->rental_total);
        $this->assertDatabaseHas('borrow_rental_extensions', [
            'id' => $id, 'status' => 'approved',
            'payment_reference' => 'CASH-EXT-'.$rental->reference.'-'.$id,
        ]);
    }

    public function test_manual_extension_transfer_requires_real_reference(): void
    {
        $rental = $this->booking();
        $id = DB::table('borrow_rental_extensions')->insertGetId([
            'rental_id' => $rental->id,
            'original_return_date' => $rental->return_date->toDateString(),
            'requested_return_date' => $rental->return_date->copy()->addDay()->toDateString(),
            'extra_days' => 1, 'extra_fee' => 200, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->admin())->post(
            route('admin.studio.extensions.approve', $id), [
                'payment_method' => 'gcash', 'payment_amount' => '200',
                'confirmed_received' => '1',
            ]
        )->assertSessionHasErrors('payment_reference');
        $this->assertDatabaseHas('borrow_rental_extensions', ['id' => $id, 'status' => 'pending']);
    }

    public function test_today_dashboard_shows_outstanding_deposit_refunds(): void
    {
        $this->booking('returned');
        $this->actingAs($this->admin())->get(route('admin.dashboard'))
            ->assertOk()->assertSee('1 deposit refunds due');
    }

    public function test_public_availability_rejects_rentals_shorter_than_three_calendar_days(): void
    {
        $rental = $this->booking();
        $start = now('Asia/Manila')->addDays(8)->toDateString();
        $end = now('Asia/Manila')->addDays(9)->toDateString();
        $this->getJson(route('dresses.availability', $rental->dress->slug).
            '?start_date='.$start.'&return_date='.$end)
            ->assertUnprocessable()->assertJsonPath('message', 'The standard rental requires at least 3 calendar days.');
    }

    public function test_customer_site_has_keyboard_skip_link_and_booking_tracker(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('Skip to main content')
            ->assertSee('TRACK BOOKING')
            ->assertSee('Track your booking');
    }
}
