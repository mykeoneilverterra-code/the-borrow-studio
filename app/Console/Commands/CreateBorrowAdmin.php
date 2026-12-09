<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateBorrowAdmin extends Command
{
    protected $signature = 'borrow:create-admin';
    protected $description = 'Securely create a new The Borrow Studio administrator';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Administrator name'));
        $email = strtolower(trim((string) $this->ask('Administrator email')));
        $password = (string) $this->secret('Strong password (at least 12 characters)');
        $confirm = (string) $this->secret('Repeat password');

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) $this->error($error);
            return self::FAILURE;
        }
        if (!hash_equals($password, $confirm)) {
            $this->error('Passwords do not match.');
            return self::FAILURE;
        }

        // Admin V3 rejects administrators without an assigned role. Bootstrap
        // one owner from the server console; subsequent users are staff and can
        // be promoted by that owner through the staff-management screen.
        $role = User::where('is_admin', true)->where('borrow_role', 'owner')->exists()
            ? 'staff' : 'owner';

        $user = new User();
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => true,
            'borrow_role' => $role,
            'borrow_active' => true,
        ]);
        $user->save();
        $this->info('Administrator account created as '.$role.'. Go to /admin/login.');
        if ($role === 'staff') {
            $this->warn('An existing owner can adjust this account in Admin V3 → Staff.');
        }
        $this->warn('Do not publish this terminal history or share credentials.');
        return self::SUCCESS;
    }
}
