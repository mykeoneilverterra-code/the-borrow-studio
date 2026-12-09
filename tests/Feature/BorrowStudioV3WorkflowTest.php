<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BorrowStudioV3WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Dress $dress;

    protected function setUp(): void
    {
        parent::setUp();

        // Do not send customer records to external services in tests.
        config()->set('google_sheets.webhook_url', '');
        config()->set('google_sheets.webhook_secret', '');

        $this->owner = User::factory()->create();
        $this->owner->forceFill([
            'is_admin' => true,
            'borrow_role' => 'owner',
            'borrow_active' => true,
        ])->save();

        $category = Category::create(['name' => 'Test Formal', 'slug' => 'test-formal']);
        $this->dress = Dress::create([
            'category_id' => $category->id,
            'name' => 'Celeste Black',
            'slug' => 'celeste-test-v3',
            'size' => 'L',
            'color' => 'Black',
            'rental_price' => 500,
            'deposit' => 1000,
            'is_active' => true,
            'is_featured' => false,
        ]);
    }

    private function rental(string $status = 'reserved', bool $paid = true, bool $depositHeld = true): Rental
    {
        $rental = Rental::create([
            'dress_id' => $this->dress->id,
            'reference' => 'TBR-V3-'.strtoupper(fake()->unique()->bothify('??????')),
            'customer_name' => 'Studio Test Customer',
            'email' => null,
            'phone' => '09123456789',
            'gcash_number' => '09123456789',
            'delivery_address' => 'Testing only',
            'start_date' => '2030-01-05',
            'return_date' => '2030-01-07',
            'rental_total' => 500,
            'security_deposit' => 1000,
            'status' => $status,
            'payment_status' => $paid ? 'paid' : 'unpaid',
            'deposit_status' => $depositHeld ? 'held' : 'not_collected',
        ]);
        $rental->forceFill([
            'rental_paid_at' => $paid ? now() : null,
            'deposit_received_at' => $depositHeld ? now() : null,
        ])->save();

        return $rental->fresh();
    }

    public function test_reservation_screen_cannot_dispatch_without_fulfillment_record(): void
    {
        $rental = $this->rental();

        $this->actingAs($this->owner)
            ->patch(route('admin.rentals.status', $rental), ['status' => 'picked_up'])
            ->assertSessionHasErrors('status');

        $this->assertSame('reserved', $rental->fresh()->status);
        $this->assertDatabaseMissing('borrow_fulfillments', ['rental_id' => $rental->id]);
    }

    public function test_reservation_screen_cannot_skip_delivery_or_return_inspection(): void
    {
        $rental = $this->rental('picked_up');

        $this->actingAs($this->owner)
            ->patch(route('admin.rentals.status', $rental), ['status' => 'ongoing'])
            ->assertSessionHasErrors('status');
        $this->actingAs($this->owner)
            ->patch(route('admin.rentals.status', $rental), ['status' => 'returned', 'inspected' => 1])
            ->assertSessionHasErrors('status');

        $this->assertSame('picked_up', $rental->fresh()->status);
        $this->assertDatabaseMissing('borrow_fulfillments', ['rental_id' => $rental->id]);
    }

    public function test_paid_reservation_can_be_confirmed_but_unpaid_cannot(): void
    {
        $paid = $this->rental('reserved', true, false);
        $unpaid = $this->rental('reserved', false, false);

        $this->actingAs($this->owner)
            ->patch(route('admin.rentals.status', $paid), ['status' => 'confirmed'])
            ->assertRedirect(route('admin.rentals.show', $paid));
        $this->actingAs($this->owner)
            ->patch(route('admin.rentals.status', $unpaid), ['status' => 'confirmed'])
            ->assertSessionHasErrors('status');

        $this->assertSame('confirmed', $paid->fresh()->status);
        $this->assertSame('reserved', $unpaid->fresh()->status);
    }

    public function test_dispatch_delivery_and_return_record_fulfillment_details(): void
    {
        $rental = $this->rental();

        $this->actingAs($this->owner)
            ->post(route('admin.studio.fulfillment.dispatch', $rental), [
                'method' => 'delivery',
                'courier' => 'Test Courier',
                'tracking_number' => 'TEST-123',
                'confirm_release' => '1',
            ])->assertRedirect();
        $this->assertSame('picked_up', $rental->fresh()->status);
        $fulfillment = DB::table('borrow_fulfillments')->where('rental_id', $rental->id)->first();
        $this->assertNotNull($fulfillment);
        $this->assertNotNull($fulfillment->dispatched_at);
        $this->assertSame('TEST-123', $fulfillment->tracking_number);

        $this->actingAs($this->owner)
            ->post(route('admin.studio.fulfillment.deliver', $rental))
            ->assertRedirect();
        $this->assertSame('ongoing', $rental->fresh()->status);
        $this->assertNotNull(DB::table('borrow_fulfillments')
            ->where('rental_id', $rental->id)->value('delivered_at'));

        $this->actingAs($this->owner)
            ->post(route('admin.studio.fulfillment.return', $rental), [
                'return_condition' => 'cleaning',
                'return_notes' => 'Inspect before cleaning.',
                'inspected' => '1',
            ])->assertRedirect();
        $this->assertSame('returned', $rental->fresh()->status);
        $fulfillment = DB::table('borrow_fulfillments')->where('rental_id', $rental->id)->first();
        $this->assertSame('cleaning', $fulfillment->return_condition);
        $this->assertNotNull($fulfillment->returned_at);
    }

    public function test_new_studio_pickup_dispatch_is_rejected(): void
    {
        $rental = $this->rental();
        $this->actingAs($this->owner)
            ->post(route('admin.studio.fulfillment.dispatch', $rental), [
                'method' => 'pickup', 'confirm_release' => '1',
            ])->assertSessionHasErrors('method');
        $this->assertDatabaseMissing('borrow_fulfillments', ['rental_id' => $rental->id]);
    }

    public function test_unpaid_rental_cannot_be_dispatched(): void
    {
        $rental = $this->rental('reserved', false, true);

        $this->actingAs($this->owner)
            ->post(route('admin.studio.fulfillment.dispatch', $rental), [
                'method' => 'delivery',
                'confirm_release' => '1',
            ])->assertSessionHasErrors('release');

        $this->assertSame('reserved', $rental->fresh()->status);
        $this->assertDatabaseMissing('borrow_fulfillments', ['rental_id' => $rental->id]);
    }

    public function test_staff_cannot_see_write_actions_on_reservation_page(): void
    {
        $rental = $this->rental();
        $staff = User::factory()->create();
        $staff->forceFill([
            'is_admin' => true,
            'borrow_role' => 'staff',
            'borrow_active' => true,
        ])->save();

        $this->actingAs($staff)->get(route('admin.rentals.show', $rental))
            ->assertOk()
            ->assertDontSee('SAVE BOOKING STATUS')
            ->assertDontSee('RECORD FULL REFUND');
        $this->actingAs($staff)
            ->post(route('admin.studio.fulfillment.dispatch', $rental), [
                'method' => 'pickup', 'confirm_release' => '1',
            ])->assertForbidden();
    }
    public function test_legacy_picked_up_rental_can_be_recorded_returned_with_inspection(): void
    {
        $rental = $this->rental('picked_up');

        $this->actingAs($this->owner)
            ->post(route('admin.studio.fulfillment.return', $rental), [
                'return_condition' => 'repair',
                'return_notes' => 'Inspect zipper before next rental.',
                'inspected' => '1',
            ])->assertRedirect();

        $this->assertSame('returned', $rental->fresh()->status);
        $fulfillment = DB::table('borrow_fulfillments')->where('rental_id', $rental->id)->first();
        $this->assertNotNull($fulfillment);
        $this->assertSame('repair', $fulfillment->return_condition);
        $this->assertNotNull($fulfillment->returned_at);
    }

}
