<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;


class AdminUserController extends Controller
{
    public function index()
    {
        $admins = AdminUser::latest()->paginate(20);

        return view('admin.admin-users.index', compact('admins'));
    }

    public function create()
    {
        $roles = ['super_admin', 'inventory_manager', 'customer_support', 'sales_officer'];

        return view('admin.admin-users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:admin_users,email',
            'phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|in:super_admin,inventory_manager,customer_support,sales_officer',
        ]);

        AdminUser::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'role' => $request->role,
        ]);

        return redirect()->route('admin.admin-users.index')
            ->with('success', 'Admin user created successfully.');
    }

    public function show(AdminUser $adminUser)
    {
        $adminUser->load(['approvedDistributions', 'inventoryTransactions', 'assignedTickets']);

        return view('admin.admin-users.show', compact('adminUser'));
    }

    public function edit(AdminUser $adminUser)
    {
        $roles = ['super_admin', 'inventory_manager', 'customer_support', 'sales_officer'];

        return view('admin.admin-users.edit', compact('adminUser', 'roles'));
    }

    public function update(Request $request, AdminUser $adminUser)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:admin_users,email,' . $adminUser->id,
            'phone' => 'nullable|string|max:20',
            'password' => 'nullable|string|min:8|confirmed',
            'role' => 'required|in:super_admin,inventory_manager,customer_support,sales_officer',
            'is_active' => 'boolean',
        ]);

        $data = [
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'role' => $request->role,
            'is_active' => $request->boolean('is_active'),
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $adminUser->update($data);

        return redirect()->route('admin.admin-users.index')
            ->with('success', 'Admin user updated successfully.');
    }

    public function destroy(AdminUser $adminUser)
    {
        // Prevent deleting yourself
        if ($adminUser->id === Auth::guard('admin')->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $adminUser->delete();

        return redirect()->route('admin.admin-users.index')
            ->with('success', 'Admin user deleted successfully.');
    }

    public function toggle(AdminUser $adminUser)
    {
        // Only super admins can toggle other admin users
        $currentAdmin = Auth::guard('admin')->user();
        if (!$currentAdmin->isSuperAdmin()) {
            return back()->with('error', 'Only super administrators can activate or deactivate admin accounts.');
        }

        // Prevent deactivating yourself
        if ($adminUser->id === $currentAdmin->id) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $adminUser->update(['is_active' => ! $adminUser->is_active]);

        return redirect()->route('admin.admin-users.index')
            ->with('success', $adminUser->is_active ? 'Admin user activated.' : 'Admin user deactivated.');
    }
}
