<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowStudioV3AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_admin_operations(): void
    {
        $this->get('/admin/studio/calendar')->assertRedirect('/admin/login');
        $this->get('/admin/studio/payments')->assertRedirect('/admin/login');
    }

    public function test_staff_cannot_manage_staff_or_settings(): void
    {
        $user=User::factory()->create();
        $user->forceFill(['is_admin'=>true,'borrow_role'=>'staff','borrow_active'=>true])->save();
        $this->actingAs($user)->get('/admin/studio/staff')->assertForbidden();
        $this->actingAs($user)->patch('/admin/studio/settings', [
            'studio_phone'=>'000','studio_location'=>'Somewhere',
        ])->assertForbidden();
    }

    public function test_disabled_admin_cannot_access_operations(): void
    {
        $user=User::factory()->create();
        $user->forceFill(['is_admin'=>true,'borrow_role'=>'staff','borrow_active'=>false])->save();
        $this->actingAs($user)->get('/admin/studio/calendar')->assertForbidden();
    }
}
