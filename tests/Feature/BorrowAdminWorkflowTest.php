<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowAdminWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_sees_a_clear_workflow_instead_of_only_dashboard_totals(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill([
            'is_admin' => true,
            'borrow_role' => 'owner',
            'borrow_active' => true,
        ])->save();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Your booking workflow')
            ->assertSee('New reservation requests')
            ->assertSee('Verify rental payment')
            ->assertSee('No new offline requests');
    }

    public function test_anonymous_visitor_cannot_see_the_admin_workflow(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }
}
