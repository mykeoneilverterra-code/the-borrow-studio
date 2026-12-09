<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowCreateAdminV3Test extends TestCase
{
    use RefreshDatabase;

    public function test_first_command_created_admin_is_owner_and_second_is_staff(): void
    {
        $this->artisan('borrow:create-admin')
            ->expectsQuestion('Administrator name', 'Studio Owner')
            ->expectsQuestion('Administrator email', 'owner@example.test')
            ->expectsQuestion('Strong password (at least 12 characters)', 'StrongPassword123!')
            ->expectsQuestion('Repeat password', 'StrongPassword123!')
            ->assertSuccessful();

        $owner = User::where('email', 'owner@example.test')->firstOrFail();
        $this->assertTrue((bool) $owner->is_admin);
        $this->assertTrue((bool) $owner->borrow_active);
        $this->assertSame('owner', $owner->borrow_role);

        $this->artisan('borrow:create-admin')
            ->expectsQuestion('Administrator name', 'Studio Staff')
            ->expectsQuestion('Administrator email', 'staff@example.test')
            ->expectsQuestion('Strong password (at least 12 characters)', 'AnotherPassword123!')
            ->expectsQuestion('Repeat password', 'AnotherPassword123!')
            ->assertSuccessful();

        $staff = User::where('email', 'staff@example.test')->firstOrFail();
        $this->assertTrue((bool) $staff->borrow_active);
        $this->assertSame('staff', $staff->borrow_role);
    }
}
