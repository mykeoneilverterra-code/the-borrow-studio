<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BorrowSmartInventoryTest extends TestCase
{
    use RefreshDatabase;

    private Dress $dress;
    private int $checkoutNumber = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('paymongo.test_mode', true);
        config()->set('paymongo.secret_key', 'sk_test_not_real');
        config()->set('google_sheets.webhook_url', '');
        config()->set('google_sheets.webhook_secret', '');
        Http::preventStrayRequests();
        Http::fake([
            'https://api.paymongo.com/*' => function () {
                $this->checkoutNumber++;
                $id = 'cs_test_phase4_'.str_pad((string) $this->checkoutNumber, 3, '0', STR_PAD_LEFT);

                return Http::response(['data' => [
                    'id' => $id,
                    'attributes' => [
                        'checkout_url' => 'https://checkout.paymongo.com/'.$id,
                        'livemode' => false,
                    ],
                ]], 200);
            },
        ]);

        $category = Category::create(['name' => 'Test Dresses', 'slug' => 'test-dresses']);
        $this->dress = Dress::create([
            'category_id' => $category->id, 'name' => 'Test Dress',
            'slug' => 'test-smart-inventory', 'size' => 'M', 'color' => 'Blue',
            'rental_price' => 500, 'deposit' => 1000,
            'is_active' => true, 'is_featured' => false,
        ]);
    }

    private function unit(string $code, string $condition = 'ready', bool $active = true): int
    {
        return DB::table('borrow_dress_units')->insertGetId([
            'dress_id' => $this->dress->id,
            'unit_code' => $code,
            'condition' => $condition,
            'is_active' => $active,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function booking(array $changes = []): array
    {
        return array_replace([
            'dress_id' => $this->dress->id,
            'customer_name' => 'Sample Customer',
            'delivery_address' => 'Sample Address',
            'phone' => '09123456789', 'gcash_number' => '09123456789',
            'accept_terms' => '1',
            'start_date' => '2030-01-05', 'return_date' => '2030-01-07',
        ], $changes);
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'is_admin' => true, 'borrow_role' => 'owner', 'borrow_active' => true,
        ])->save();

        return $user;
    }

    public function test_no_registered_units_preserves_one_booking_per_dress(): void
    {
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $this->post(route('booking.store'), $this->booking())->assertSessionHasErrors('start_date');

        $this->assertDatabaseCount('rentals', 1);
        $this->assertNull(Rental::sole()->dress_unit_id);
    }

    public function test_two_ready_units_allow_two_overlapping_bookings_but_not_three(): void
    {
        $firstUnit = $this->unit('TBS-M-001');
        $secondUnit = $this->unit('TBS-M-002');

        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $this->post(route('booking.store'), $this->booking())->assertSessionHasErrors('start_date');

        $this->assertDatabaseCount('rentals', 2);
        $this->assertSame([$firstUnit, $secondUnit], Rental::orderBy('id')
            ->pluck('dress_unit_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_return_date_is_inclusive_for_same_physical_unit(): void
    {
        $unit = $this->unit('TBS-M-001');
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $this->post(route('booking.store'), $this->booking([
            'start_date' => '2030-01-07', 'return_date' => '2030-01-09',
        ]))->assertSessionHasErrors('start_date');
        $this->post(route('booking.store'), $this->booking([
            'start_date' => '2030-01-08', 'return_date' => '2030-01-10',
        ]))->assertRedirect();

        $this->assertDatabaseCount('rentals', 2);
        $this->assertEquals([$unit, $unit], Rental::orderBy('id')->pluck('dress_unit_id')->all());
    }

    public function test_cleaning_repair_and_inactive_units_do_not_count_as_stock(): void
    {
        $this->unit('TBS-CLEANING', 'cleaning');
        $this->unit('TBS-REPAIR', 'repair');
        $this->unit('TBS-INACTIVE', 'ready', false);
        $ready = $this->unit('TBS-READY');

        $this->getJson(route('dresses.availability', $this->dress->slug)
            .'?start_date=2030-01-05&return_date=2030-01-07')
            ->assertOk()->assertJsonPath('available', true)->assertJsonPath('remaining_units', 1);
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $this->assertSame($ready, (int) Rental::sole()->dress_unit_id);
        $this->post(route('booking.store'), $this->booking())->assertSessionHasErrors('start_date');
    }

    public function test_legacy_unassigned_booking_conservatively_blocks_added_units(): void
    {
        $this->unit('TBS-M-001');
        $this->unit('TBS-M-002');
        Rental::create([
            'dress_id' => $this->dress->id, 'reference' => 'TBR-LEGACY-UNIT-01',
            'customer_name' => 'Legacy Customer', 'email' => null,
            'phone' => '09123456789', 'gcash_number' => '09123456789',
            'delivery_address' => 'Test', 'start_date' => '2030-01-05',
            'return_date' => '2030-01-07', 'rental_total' => 500,
            'security_deposit' => 1000, 'status' => 'reserved',
            'payment_status' => 'paid', 'deposit_status' => 'not_collected',
        ]);

        $this->getJson(route('dresses.availability', $this->dress->slug)
            .'?start_date=2030-01-05&return_date=2030-01-07')
            ->assertOk()->assertJsonPath('available', false)->assertJsonPath('remaining_units', 0);
        $this->post(route('booking.store'), $this->booking())->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('rentals', 1);
    }

    public function test_availability_preview_rejects_bad_dates_and_reports_stock(): void
    {
        $this->unit('TBS-M-001');
        $url = route('dresses.availability', $this->dress->slug);
        $this->getJson($url.'?start_date=2030-01-05&return_date=2030-01-07')
            ->assertOk()->assertJsonPath('remaining_units', 1);
        $this->getJson($url.'?start_date=2030-01-09&return_date=2030-01-07')
            ->assertUnprocessable();
        $this->getJson($url.'?start_date=2030-01-05&return_date=2030-02-10')
            ->assertUnprocessable();
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $this->getJson($url.'?start_date=2030-01-05&return_date=2030-01-07')
            ->assertOk()->assertJsonPath('available', false);
    }

    public function test_admin_cannot_disable_unit_with_future_reservations(): void
    {
        $unit = $this->unit('TBS-M-001');
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $this->actingAs($this->owner())
            ->patch(route('admin.studio.units.update', $unit), [
                'condition' => 'repair', 'is_active' => '0',
            ])->assertSessionHasErrors('condition');

        $this->assertDatabaseHas('borrow_dress_units', [
            'id' => $unit, 'condition' => 'ready', 'is_active' => true,
        ]);
    }

    public function test_return_inspection_updates_assigned_unit_and_prevents_new_booking(): void
    {
        $unit = $this->unit('TBS-M-001');
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $rental = Rental::sole();
        $rental->forceFill(['status' => 'ongoing'])->save();

        $this->actingAs($this->owner())
            ->post(route('admin.studio.fulfillment.return', $rental), [
                'return_condition' => 'cleaning', 'return_notes' => 'Needs laundry',
                'inspected' => '1',
            ])->assertRedirect();

        $this->assertSame('returned', $rental->fresh()->status);
        $this->assertDatabaseHas('borrow_dress_units', ['id' => $unit, 'condition' => 'cleaning']);
        $this->post(route('booking.store'), $this->booking([
            'start_date' => '2030-01-08', 'return_date' => '2030-01-10',
        ]))->assertSessionHasErrors('start_date');
    }

    public function test_dispatch_rejects_unit_not_ready_at_release_time(): void
    {
        $unit = $this->unit('TBS-M-001');
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $rental = Rental::sole();
        $rental->forceFill([
            'status' => 'reserved', 'payment_status' => 'paid',
            'rental_paid_at' => now(), 'deposit_status' => 'held',
            'deposit_received_at' => now(),
        ])->save();

        // Simulates a prior return inspection or an emergency physical issue.
        DB::table('borrow_dress_units')->where('id', $unit)->update(['condition' => 'repair']);
        $this->actingAs($this->owner())
            ->post(route('admin.studio.fulfillment.dispatch', $rental), [
                'method' => 'delivery', 'confirm_release' => '1',
            ])->assertSessionHasErrors('release');

        $this->assertSame('reserved', $rental->fresh()->status);
        $this->assertDatabaseMissing('borrow_fulfillments', ['rental_id' => $rental->id]);
    }

    public function test_still_out_unit_blocks_new_dates_even_after_scheduled_return(): void
    {
        $unit = $this->unit('TBS-M-001');
        $this->post(route('booking.store'), $this->booking())->assertRedirect();
        $rental = Rental::sole();
        $rental->forceFill(['status' => 'picked_up'])->save();

        $this->getJson(route('dresses.availability', $this->dress->slug)
            .'?start_date=2030-01-08&return_date=2030-01-10')
            ->assertOk()->assertJsonPath('available', false);
        $this->post(route('booking.store'), $this->booking([
            'start_date' => '2030-01-08', 'return_date' => '2030-01-10',
        ]))->assertSessionHasErrors('start_date');

        // The unit is released only after an actual recorded inspection.
        $this->actingAs($this->owner())
            ->post(route('admin.studio.fulfillment.return', $rental), [
                'return_condition' => 'ready', 'inspected' => '1',
            ])->assertRedirect();
        $this->post(route('booking.store'), $this->booking([
            'start_date' => '2030-01-08', 'return_date' => '2030-01-10',
        ]))->assertRedirect();

        $this->assertDatabaseCount('rentals', 2);
        $this->assertSame($unit, (int) Rental::orderByDesc('id')->firstOrFail()->dress_unit_id);
    }

    public function test_admin_cannot_deactivate_an_overdue_unit_still_out(): void
    {
        $unit = $this->unit('TBS-M-001');
        Rental::create([
            'dress_id' => $this->dress->id, 'dress_unit_id' => $unit,
            'reference' => 'TBR-OUTSTANDING-01', 'customer_name' => 'Overdue Test',
            'email' => null, 'phone' => '09123456789',
            'start_date' => '2025-01-01', 'return_date' => '2025-01-03',
            'rental_total' => 500, 'status' => 'late',
        ]);

        $this->actingAs($this->owner())
            ->patch(route('admin.studio.units.update', $unit), [
                'condition' => 'repair', 'is_active' => '0',
            ])->assertSessionHasErrors('condition');
        $this->assertDatabaseHas('borrow_dress_units', [
            'id' => $unit, 'condition' => 'ready', 'is_active' => true,
        ]);
    }

}
