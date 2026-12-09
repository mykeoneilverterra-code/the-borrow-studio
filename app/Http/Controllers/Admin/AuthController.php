<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Http\Requests\AdminLoginRequest;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function show(Request $request)
    {
        if (Auth::guard('web')->check() && Auth::guard('web')->user()->is_admin
            && Auth::guard('web')->user()->borrow_active
            && in_array(Auth::guard('web')->user()->borrow_role, ['owner', 'manager', 'staff'], true)) {
            return redirect()->route('admin.dashboard');
        }
        return response()->view('admin.auth.login', [], 200, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function login(AdminLoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();

        // Never authenticate ordinary users into the administrator area.
        if (Auth::guard('web')->attempt([
            'email' => strtolower(trim($credentials['email'])),
            'password' => $credentials['password'],
            'is_admin' => 1,
            'borrow_active' => 1,
        ], false)) {
            if (in_array(Auth::guard('web')->user()->borrow_role, ['owner', 'manager', 'staff'], true)) {
                $request->session()->regenerate();
                return redirect()->intended(route('admin.dashboard'));
            }
            // Legacy unassigned roles do not get authenticated admin sessions.
            Auth::guard('web')->logout();
        }

        return back()->withErrors([
            'email' => 'Invalid administrator credentials.',
        ])->onlyInput('email');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('admin.login')->with('success', 'Signed out securely.');
    }
}
