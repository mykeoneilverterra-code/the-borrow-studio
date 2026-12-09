<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotAdminPasswordRequest;
use App\Http\Requests\ResetAdminPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    private function adminCredentials(array $data): array
    {
        return array_merge($data, [
            'is_admin' => true,
            'borrow_active' => true,
            'borrow_role' => ['owner', 'manager', 'staff'],
        ]);
    }

    public function forgot()
    {
        return response()->view('admin.auth.password', ['reset' => false], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function email(ForgotAdminPasswordRequest $request)
    {
        try {
            Password::broker('users')->sendResetLink($this->adminCredentials($request->validated()));
        } catch (\Throwable $exception) {
            // Do not log reset links, email addresses, or mail transport payloads here.
            \Illuminate\Support\Facades\Log::warning('Administrator password reset delivery failed.');
        }
        // Same response for unknown, inactive, and valid accounts.
        return back()->with('status', 'If this is an active staff account, a reset link will be sent.');
    }

    public function show(Request $request, string $token)
    {
        return response()->view('admin.auth.password', ['reset' => true, 'token' => $token, 'email' => $request->query('email', '')], 200, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function update(ResetAdminPasswordRequest $request)
    {
        $status = Password::broker('users')->reset($this->adminCredentials($request->validated()), function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password)])->setRememberToken(Str::random(60));
            $user->save();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'The reset link is invalid or expired. Request a new link.'])->onlyInput('email');
        }
        return redirect()->route('admin.login')->with('success', 'Password updated. Sign in with your new password.');
    }
}
