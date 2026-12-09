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

class BorrowPhase6CompleteTest extends TestCase
{
    use RefreshDatabase;

    private Dress $dress;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('google_sheets.webhook_url', '');
        config()->set('google_sheets.webhook_secret', '');
        config()->set('paymongo.secret_key', '');
        config()->set('paymongo.test_mode', false);
        Http::preventStrayRequests();
        $category = Category::create(['name' => 'Evening', 'slug' => 'evening']);
        $this->dress = Dress::create([
            'category_id' => $category->id, 'name' => 'Bella Cream',
            'slug' => 'bella-cream-phase6', 'size' => 'S-M', 'color' => 'Cream',
            'rental_price' => 500, 'deposit' => 1000,
            'is_active' => true, 'is_featured' => false,
        ]);
    }

    private function book(array $changes = []): Rental
    {
        $this->post(route('booking.store'), array_replace([
            'dress_id' => $this->dress->id,
            'customer_name' => 'Test Client', 'phone' => '09123456789',
            'delivery_address' => 'Testing only, Philippines', 'accept_terms' => 1,
            'start_date' => '2030-01-05', 'return_date' => '2030-01-07',
        ], $changes))->assertRedirect();
        return Rental::orderByDesc('id')->firstOrFail();
    }

    private function admin(string $role = 'owner'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'borrow_role' => $role, 'borrow_active' => true])->save();
        return $user;
    }

    private function pay(Rental $rental): void
    {
        $this->actingAs($this->admin())->post(route('admin.rentals.payment.verify', $rental), [
            'payment_reference' => 'CASH-RECEIPT-100',
            'payment_amount' => '500.00', 'confirmed_received' => 1,
        ])->assertRedirect();
        $this->assertSame('paid', $rental->fresh()->payment_status);
    }

    public function test_tracking_requires_reference_and_correct_phone_number(): void
    {
        $rental = $this->book();
        $this->get(route('booking.track'))->assertOk()->assertSee('Find your');
        $this->post(route('booking.track.lookup'), [
            'reference' => $rental->reference, 'phone' => '09999999999',
        ])->assertSessionHasErrors('reference');
        $this->post(route('booking.track.lookup'), [
            'reference' => $rental->reference, 'phone' => '09123456789',
        ])->assertOk()->assertSee('Bella Cream')->assertSee($rental->reference);
    }

    public function test_unpaid_requests_cannot_extend_or_approve_as_paid(): void
    {
        $rental = $this->book();
        $this->post(route('booking.extension.request'), [
            'reference' => $rental->reference, 'phone' => '09123456789',
            'requested_return_date' => '2030-01-09',
        ])->assertSessionHasErrors('requested_return_date');
        $this->assertDatabaseCount('borrow_rental_extensions', 0);
    }

    public function test_approved_extension_requires_real_extra_payment_and_updates_rental_dates(): void
    {
        $rental = $this->book();
        $this->pay($rental);
        $data = ['reference' => $rental->reference, 'phone' => '09123456789',
            'requested_return_date' => '2030-01-09'];
        $this->post(route('booking.extension.request'), $data)->assertRedirect(route('booking.track'));
        $this->post(route('booking.extension.request'), $data)->assertSessionHasErrors('requested_return_date');
        $ext = DB::table('borrow_rental_extensions')->first();
        $this->assertSame('400.00', number_format((float) $ext->extra_fee, 2, '.', ''));
        $url = route('admin.studio.extensions.approve', $ext->id);
        $this->app['auth']->logout();
        $this->post($url, ['payment_reference' => 'CASH-EXT-100', 'payment_amount' => '400.00', 'confirmed_received' => 1])->assertRedirect(route('admin.login'));
        $this->actingAs($this->admin('staff'))->post($url, [
            'payment_reference' => 'CASH-EXT-100', 'payment_amount' => '400.00', 'confirmed_received' => 1,
        ])->assertForbidden();
        $this->actingAs($this->admin('manager'))->post($url, [
            'payment_reference' => 'CASH-EXT-100', 'payment_amount' => '100.00', 'confirmed_received' => 1,
        ])->assertSessionHasErrors('payment_amount');
        $this->post($url, [
            'payment_reference' => 'CASH-EXT-100', 'payment_amount' => '400.00', 'confirmed_received' => 1,
        ])->assertRedirect();
        $this->assertSame('2030-01-09', $rental->fresh()->return_date->toDateString());
        $this->assertSame('900.00', $rental->fresh()->rental_total);
        $this->assertDatabaseHas('borrow_rental_extensions', ['id' => $ext->id, 'status' => 'approved']);
        $this->assertDatabaseHas('borrow_admin_audit_logs', ['rental_id' => $rental->id, 'action' => 'extension_approved']);
        $this->post($url, [
            'payment_reference' => 'CASH-EXT-100', 'payment_amount' => '400.00', 'confirmed_received' => 1,
        ])->assertSessionHasErrors('payment_reference');
    }

    public function test_extension_approval_refuses_double_booked_dates(): void
    {
        $first = $this->book();
        $this->pay($first);
        $this->post(route('booking.extension.request'), [
            'reference' => $first->reference, 'phone' => '09123456789',
            'requested_return_date' => '2030-01-09',
        ])->assertRedirect();
        $this->book(['customer_name' => 'Other', 'phone' => '09912345678',
            'start_date' => '2030-01-08', 'return_date' => '2030-01-10']);
        $ext = DB::table('borrow_rental_extensions')->first();
        $this->actingAs($this->admin('manager'))->post(route('admin.studio.extensions.approve', $ext->id), [
            'payment_reference' => 'REC-400', 'payment_amount' => '400.00', 'confirmed_received' => 1,
        ])->assertSessionHasErrors('payment_reference');
        $this->assertSame('2030-01-07', $first->fresh()->return_date->toDateString());
        $this->assertDatabaseHas('borrow_rental_extensions', ['id' => $ext->id, 'status' => 'pending']);
    }

    public function test_manager_can_reject_extension_without_moving_booking_date(): void
    {
        $rental = $this->book();
        $this->pay($rental);
        $this->post(route('booking.extension.request'), [
            'reference' => $rental->reference, 'phone' => '09123456789',
            'requested_return_date' => '2030-01-09',
        ])->assertRedirect();
        $ext = DB::table('borrow_rental_extensions')->first();
        $this->actingAs($this->admin('manager'))->post(route('admin.studio.extensions.reject', $ext->id), [
            'note' => 'Another booking is scheduled for those dates.',
        ])->assertRedirect(route('admin.studio.extensions'));
        $this->assertSame('2030-01-07', $rental->fresh()->return_date->toDateString());
        $this->assertDatabaseHas('borrow_rental_extensions', ['id' => $ext->id, 'status' => 'rejected']);
    }
}
