<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class BorrowAdminFocusRebuildTest extends TestCase
{
    use RefreshDatabase;
    public function test_existing_owner_account_sees_rebuilt_admin_and_booking_inbox(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true, 'borrow_active' => true, 'borrow_role' => 'owner'])->save();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('New reservation requests')->assertSee('Bookings')->assertSee('More tools');
        $this->get(route('admin.rentals.index'))->assertOk()
            ->assertSee('Bookings, made simple.')->assertSee('Needs review');
    }
    public function test_unauthenticated_user_cannot_open_rebuilt_admin(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.rentals.index'))->assertRedirect(route('admin.login'));
    }
    public function test_staff_sees_operational_navigation_but_not_staff_management_link(): void
    {
        $staff = User::factory()->create();
        $staff->forceFill(['is_admin' => true, 'borrow_active' => true, 'borrow_role' => 'staff'])->save();
        $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('Staff &amp; permissions', false);
    }
}
