<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Notification, Password};
use Tests\TestCase;

class Webdev3RevisedPhaseOneTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'staff', bool $active = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'borrow_role' => $role, 'borrow_active' => $active])->save();
        return $user;
    }

    public function test_guest_routes_remain_public_and_registration_is_not_public(): void
    {
        $this->get('/')->assertOk();
        $this->get('/collection')->assertOk();
        $this->get('/register')->assertNotFound();
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->post(route('booking.store'), [])->assertSessionHasErrors(['dress_id', 'customer_name', 'accept_terms']);
    }

    public function test_owner_creates_staff_but_cannot_create_another_owner(): void
    {
        $this->actingAs($this->admin('owner'));
        $data = ['name' => 'Demo Staff', 'email' => 'demo-staff@example.test', 'password' => 'DemoPassword123!', 'password_confirmation' => 'DemoPassword123!', 'role' => 'owner'];
        $this->from(route('admin.studio.staff.index'))->post(route('admin.studio.staff.store'), $data)->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $data['role'] = 'staff';
        $this->post(route('admin.studio.staff.store'), $data)->assertRedirect();
        $staff = User::where('email', $data['email'])->firstOrFail();
        $this->assertTrue((bool) $staff->is_admin);
        $this->assertSame('staff', $staff->borrow_role);
        $this->assertTrue(Hash::check($data['password'], $staff->password));
        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.authenticate'), ['email' => $data['email'], 'password' => $data['password']])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($staff);
    }

    public function test_staff_cannot_create_accounts_or_dresses_and_manager_validation_works(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('admin.studio.staff.index'))->assertForbidden();
        $this->post(route('admin.studio.staff.store'), [])->assertForbidden();
        $this->get(route('admin.dresses.create'))->assertForbidden();
        $this->post(route('admin.dresses.store'), [])->assertForbidden();
        $this->actingAs($this->admin('manager'));
        $this->post(route('admin.studio.staff.store'), [])->assertForbidden();
        $this->from(route('admin.dresses.create'))->post(route('admin.dresses.store'), ['name' => 'Demo Dress'])->assertSessionHasErrors(['slug', 'category_id'])->assertSessionHasInput('name', 'Demo Dress');
    }

    public function test_only_active_admins_receive_reset_links(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $disabled = $this->admin('staff', false);
        $ordinary = User::factory()->create();
        foreach ([$admin, $disabled, $ordinary] as $user) {
            $this->from(route('admin.password.request'))->post(route('admin.password.email'), ['email' => $user->email])->assertSessionHas('status');
        }
        Notification::assertSentTo($admin, ResetPassword::class);
        Notification::assertNotSentTo($disabled, ResetPassword::class);
        Notification::assertNotSentTo($ordinary, ResetPassword::class);
    }

    public function test_reset_updates_password_and_token_cannot_be_reused(): void
    {
        $admin = $this->admin();
        $token = Password::broker('users')->createToken($admin);
        $data = ['email' => $admin->email, 'token' => $token, 'password' => 'NewDemoPassword123!', 'password_confirmation' => 'NewDemoPassword123!'];
        $this->get(route('admin.password.reset', ['token' => $token, 'email' => $admin->email]))->assertOk();
        $this->post(route('admin.password.update'), $data)->assertRedirect(route('admin.login'));
        $this->assertTrue(Hash::check($data['password'], $admin->fresh()->password));
        $this->post(route('admin.password.update'), $data)->assertSessionHasErrors('email');
    }

    public function test_token_cannot_reset_disabled_or_ordinary_accounts(): void
    {
        foreach ([$this->admin('staff', false), User::factory()->create()] as $user) {
            $before = $user->password;
            $token = Password::broker('users')->createToken($user);
            $this->post(route('admin.password.update'), ['email' => $user->email, 'token' => $token, 'password' => 'NewDemoPassword123!', 'password_confirmation' => 'NewDemoPassword123!'])->assertSessionHasErrors('email');
            $this->assertSame($before, $user->fresh()->password);
        }
    }
}
