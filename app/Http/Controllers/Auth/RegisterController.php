<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\MembershipTier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{
    public function showRegistrationForm()
    {
        $statesList = \Illuminate\Support\Facades\Schema::hasTable('nigerian_states')
            ? \App\Models\NigerianState::active()->ordered()->pluck('name')->all()
            : [];

        return view('auth.register', compact('statesList'));
    }

    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|string|unique:users,phone',
            'password' => 'required|string|min:8|confirmed',
            'address' => 'required|string',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $tier = MembershipTier::where('slug', 'bronze')->first() ?? MembershipTier::active()->ordered()->first();

        $user = User::create([
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'address' => $request->address,
            'city' => $request->city,
            'state' => $request->state,
            'country' => 'Nigeria',
            'current_tier_id' => $tier?->id,
            'is_active' => true,
        ]);

        // New customers are active immediately; sign them in and take them
        // straight to the marketplace storefront rather than the member dashboard.
        $request->session()->regenerate();
        Auth::login($user);
        $user->updateLastLogin();

        session()->put('marketplace_state', $request->state);

        return redirect()->route('marketplace.home')
            ->with('success', 'Registration Successful! Welcome to the FoodChain Marketplace.');
    }
}
