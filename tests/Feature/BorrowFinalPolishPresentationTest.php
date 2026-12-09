<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BorrowFinalPolishPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function rental(string $status, string $depositStatus): Rental
    {
        $category = Category::create(['name' => 'Polish Formal', 'slug' => 'polish-formal']);
        $dress = Dress::create([
            'category_id' => $category->id,
            'name' => 'Test Dress', 'slug' => 'test-dress-polish',
            'size' => 'L', 'color' => 'Cream', 'rental_price' => 500,
            'deposit' => 1000, 'is_active' => true, 'is_featured' => false,
        ]);
        $rental = Rental::create([
            'dress_id' => $dress->id, 'reference' => 'TBR-POLISH-TEST-001',
            'customer_name' => 'Rental Test', 'phone' => '09123456789',
            'delivery_address' => 'Test courier address',
            'start_date' => now('Asia/Manila')->addDays(2)->toDateString(),
            'return_date' => now('Asia/Manila')->addDays(4)->toDateString(),
            'rental_total' => 500, 'security_deposit' => 1000,
            'status' => $status, 'payment_status' => 'paid',
            'rental_paid_at' => now(), 'deposit_status' => $depositStatus,
        ]);
        $rental->forceFill([
            'deposit_received_at' => now(),
            'deposit_refunded_at' => $depositStatus === 'refunded' ? now() : null,
        ])->save();
        return $rental->fresh();
    }

    private function asOwner(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'borrow_active' => true, 'borrow_role' => 'owner'])->save();
        $this->actingAs($user);
    }

    public function test_refunded_booking_displays_consistent_refund_and_completed_checklist(): void
    {
        $rental = $this->rental('returned', 'refunded');
        $this->asOwner();

        $this->get(route('admin.rentals.review', $rental))
            ->assertOk()
            ->assertSee('Fully refunded')
            ->assertSee('Rental completed')
            ->assertSee('<span class="neo-num">✓</span><div><b>Collect refundable deposit</b>', false)
            ->assertDontSee('Not collected');

        $this->post(route('booking.track.lookup'), [
            'reference' => $rental->reference,
            'phone' => '09123456789',
        ])->assertOk()->assertSee('Fully refunded');
    }

    public function test_dispatch_status_uses_courier_wording_without_changing_db_status(): void
    {
        $rental = $this->rental('picked_up', 'held');
        DB::table('borrow_fulfillments')->insert([
            'rental_id' => $rental->id, 'method' => 'delivery',
            'dispatched_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->asOwner();
        $this->get(route('admin.rentals.review', $rental))
            ->assertOk()->assertSee('Dispatched to courier');
        $this->post(route('booking.track.lookup'), [
            'reference' => $rental->reference,
            'phone' => '09123456789',
        ])->assertOk()->assertSee('Dispatched to courier');
        $this->assertSame('picked_up', $rental->fresh()->status);
    }

    public function test_historical_pickup_is_not_mislabelled_as_courier_dispatch(): void
    {
        $rental = $this->rental('picked_up', 'held');
        DB::table('borrow_fulfillments')->insert([
            'rental_id' => $rental->id, 'method' => 'pickup',
            'dispatched_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->asOwner();
        $this->get(route('admin.rentals.review', $rental))
            ->assertOk()->assertSee('Collected (legacy)')
            ->assertDontSee('Dispatched to courier');
    }

    public function test_homepage_is_about_us_and_does_not_advertise_studio_pickup(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('About Us')
            ->assertSee('courier delivery')
            ->assertDontSee('Our studio')
            ->assertDontSee('Choose your pickup date');
    }

    public function test_legacy_booking_explains_unregistered_unit_without_claiming_assignment(): void
    {
        $rental = $this->rental('reserved', 'held');
        $this->asOwner();
        $this->get(route('admin.rentals.review', $rental))
            ->assertOk()->assertSee('Single garment / legacy stock')
            ->assertSee('Record handover to courier');
        $this->assertNull($rental->fresh()->dress_unit_id);
    }
}
