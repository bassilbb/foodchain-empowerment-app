<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt(
            $request->only('email', 'password'),
            $request->boolean('remember')
        )) {
            $request->session()->regenerate();

            $user = Auth::user();
            $user->updateLastLogin();

            // Vendors go straight to the Vendor Centre. `intended` is bypassed on
            // purpose: the session usually still holds the last page the user was
            // bounced from (often the customer dashboard), which would drop a
            // vendor into the member area instead of their store.
            if ($user->marketplaceVendor && $user->marketplaceVendor->isApproved()) {
                return redirect()->route('vendor.dashboard');
            }

            // Customers land on the marketplace storefront; their account
            // dashboard remains available from the account menu.
            return redirect()->intended(route('marketplace.home'));
        }

        throw ValidationException::withMessages([
            'email' => 'The provided credentials do not match our records.',
        ]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
