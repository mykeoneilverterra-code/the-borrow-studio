<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/rentals')->assertRedirect('/admin/login');
        $this->get('/admin/dresses')->assertRedirect('/admin/login');
    }

    public function test_regular_user_cannot_access_admin(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => false])->save();
        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_admin_can_open_dashboard_and_reservations(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'borrow_role' => 'owner', 'borrow_active' => true])->save();
        $this->actingAs($user)->get('/admin')->assertOk();
        $this->actingAs($user)->get('/admin/rentals')->assertOk();
    }

    public function test_non_admin_credentials_are_not_accepted_by_admin_login(): void
    {
        $user = User::factory()->create(['password' => bcrypt('OrdinaryUserPassword123!')]);
        $user->forceFill(['is_admin' => false])->save();
        $this->post('/admin/login', [
            'email' => $user->email,
            'password' => 'OrdinaryUserPassword123!',
        ])->assertSessionHasErrors('email');
    }
    public function test_disabled_admin_cannot_login(): void
    {
        $user = User::factory()->create(['password' => bcrypt('DisabledPassword123!')]);
        $user->forceFill(['is_admin' => true, 'borrow_role' => 'staff', 'borrow_active' => false])->save();

        $this->post('/admin/login', [
            'email' => $user->email,
            'password' => 'DisabledPassword123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

}
