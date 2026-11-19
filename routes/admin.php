<?php

// routes/admin.php
// Create this new file for admin routes

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DistributionController;
use App\Http\Controllers\Admin\FoodAssistanceController;
use App\Http\Controllers\Admin\FoodAssistancePlanTierController;
use App\Http\Controllers\Admin\FoodItemController;
use App\Http\Controllers\Admin\FoodLoanController;
use App\Http\Controllers\Admin\FoodSupportController;
use App\Http\Controllers\Admin\ImageResearchController;
use App\Http\Controllers\Admin\IncidentController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\IssuanceController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\ManualInvoiceController;
use App\Http\Controllers\Admin\ManualInvoicePaymentController;
use App\Http\Controllers\Admin\ManualInvoiceReportController;
use App\Http\Controllers\Admin\ManualPaymentController;
use App\Http\Controllers\Admin\MembershipTierController;
use App\Http\Controllers\Admin\PackageController;
use App\Http\Controllers\Admin\PageContentController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\ProductPriceImportController;
use App\Http\Controllers\Admin\TeamMemberController;
use App\Http\Controllers\Admin\MarketplaceReportController;
use App\Http\Controllers\Admin\ServiceChargeReportController;
use App\Http\Controllers\Admin\ServiceChargeSettingsController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\SupportController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

// Admin Login (no guest middleware — accessible to all)
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/login', [AuthController::class, 'login'])->name('admin.login.post');

// Authenticated admin routes
Route::middleware(['admin'])->group(function () {
    // Logout (all roles)
    Route::match(['GET', 'POST'], '/logout', [AuthController::class, 'logout'])->name('admin.logout');

    // Dashboard (all roles)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('admin.dashboard');

    // Admin User Management (super_admin only)
    Route::prefix('admin-users')->name('admin.admin-users.')->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        Route::get('/create', [AdminUserController::class, 'create'])->name('create');
        Route::post('/', [AdminUserController::class, 'store'])->name('store');
        Route::get('/{adminUser}', [AdminUserController::class, 'show'])->name('show');
        Route::get('/{adminUser}/edit', [AdminUserController::class, 'edit'])->name('edit');
        Route::put('/{adminUser}', [AdminUserController::class, 'update'])->name('update');
        Route::delete('/{adminUser}', [AdminUserController::class, 'destroy'])->name('destroy');
        Route::post('/{adminUser}/toggle', [AdminUserController::class, 'toggle'])->name('toggle');
        Route::get('/{adminUser}/referrals', [AdminUserController::class, 'show'])->name('referrals');
        Route::post('/{adminUser}/activate', [AdminUserController::class, 'update'])->name('activate');
        Route::post('/{adminUser}/deactivate', [AdminUserController::class, 'update'])->name('deactivate');
        Route::get('/export/excel', [AdminUserController::class, 'index'])->name('export.excel');
    });

    // User Management (all roles) - regular platform users
    Route::prefix('users')->name('admin.users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/{user}', [UserController::class, 'show'])->name('show');
        Route::get('/{user}/referrals', [UserController::class, 'referrals'])->name('referrals');
        Route::post('/{user}/activate', [UserController::class, 'activate'])->name('activate');
        Route::post('/{user}/deactivate', [UserController::class, 'deactivate'])->name('deactivate');
        Route::post('/{user}/toggle', [UserController::class, 'toggle'])->name('toggle');
        Route::post('/{user}/upgrade-tier', [UserController::class, 'upgradeTier'])->name('upgrade-tier');
        Route::post('/{user}/update-tier', [UserController::class, 'updateTier'])->name('update-tier');
        Route::get('/export/excel', [UserController::class, 'exportExcel'])->name('export.excel');
    });

    // --- Manual (offline) invoices ---
    // Deliberately outside the super_admin/inventory_manager group so a
    // sales_officer can use it through the granular manual_invoice_*
    // permissions. These invoices never create marketplace orders.
    Route::prefix('manual-invoices')->name('admin.manual-invoices.')->group(function () {
        Route::get('/', [ManualInvoiceController::class, 'index'])->name('index');
        Route::get('/products', [ManualInvoiceController::class, 'products'])->name('products');
        Route::get('/create', [ManualInvoiceController::class, 'create'])->name('create');
        Route::post('/', [ManualInvoiceController::class, 'store'])->name('store');
        Route::get('/{manualInvoice}', [ManualInvoiceController::class, 'show'])->name('show');
        Route::get('/{manualInvoice}/edit', [ManualInvoiceController::class, 'edit'])->name('edit');
        Route::put('/{manualInvoice}', [ManualInvoiceController::class, 'update'])->name('update');
        Route::delete('/{manualInvoice}', [ManualInvoiceController::class, 'destroy'])->name('destroy');
        Route::get('/{manualInvoice}/pdf', [ManualInvoiceController::class, 'pdf'])->name('pdf');
        Route::get('/{manualInvoice}/print', [ManualInvoiceController::class, 'print'])->name('print');
        Route::post('/{manualInvoice}/send', [ManualInvoiceController::class, 'send'])->name('send');
        Route::post('/{manualInvoice}/duplicate', [ManualInvoiceController::class, 'duplicate'])->name('duplicate');
        Route::post('/{manualInvoice}/cancel', [ManualInvoiceController::class, 'cancel'])->name('cancel');
        Route::post('/{manualInvoice}/payments', [ManualInvoicePaymentController::class, 'store'])->name('payments.store');
        Route::post('/payments/{payment}/reverse', [ManualInvoicePaymentController::class, 'reverse'])->name('payments.reverse');
    });

    Route::prefix('manual-invoice-reports')->name('admin.manual-invoice-reports.')->group(function () {
        Route::get('/', [ManualInvoiceReportController::class, 'index'])->name('index');
        Route::get('/export/{format}', [ManualInvoiceReportController::class, 'export'])
            ->whereIn('format', ['csv', 'xlsx', 'pdf'])
            ->name('export');
    });

    // --- Operations (super_admin + inventory_manager) ---
    Route::middleware('role:super_admin,inventory_manager')->group(function () {
        // Inventory Management
        Route::prefix('inventory')->name('admin.inventory.')->group(function () {
            Route::get('/', [InventoryController::class, 'index'])->name('index');
            Route::get('/transactions', [InventoryController::class, 'transactions'])->name('transactions');
            Route::post('/add-stock', [InventoryController::class, 'addStock'])->name('add-stock');
            Route::post('/remove-stock', [InventoryController::class, 'removeStock'])->name('remove-stock');
            Route::get('/low-stock', [InventoryController::class, 'lowStock'])->name('low-stock');
        });

        // Food Items Management
        Route::resource('food-items', FoodItemController::class, ['as' => 'admin']);

        // Distribution Management
        Route::prefix('distributions')->name('admin.distributions.')->group(function () {
            Route::get('/', [DistributionController::class, 'index'])->name('index');
            Route::get('/create', [DistributionController::class, 'create'])->name('create');
            Route::post('/', [DistributionController::class, 'store'])->name('store');
            Route::get('/package-items/{package}', [DistributionController::class, 'packageItems'])->name('package-items');
            Route::get('/{distribution}/edit', [DistributionController::class, 'edit'])->name('edit');
            Route::put('/{distribution}', [DistributionController::class, 'update'])->name('update');
            Route::get('/{distribution}', [DistributionController::class, 'show'])->name('show');
            Route::post('/{distribution}/approve', [DistributionController::class, 'approve'])->name('approve');
            Route::post('/{distribution}/package', [DistributionController::class, 'markAsPackaged'])->name('package');
            Route::post('/{distribution}/dispatch', [DistributionController::class, 'dispatch'])->name('dispatch');
            Route::post('/{distribution}/deliver', [DistributionController::class, 'deliver'])->name('deliver');
            Route::post('/{distribution}/cancel', [DistributionController::class, 'cancel'])->name('cancel');
        });

        // Food Package Management
        Route::resource('packages', PackageController::class, ['as' => 'admin']);

        // Pickup Locations
        Route::resource('locations', LocationController::class, ['as' => 'admin']);

        // Issuance Management (voucher-based collection lookup)
        Route::prefix('issuance')->name('admin.issuance.')->group(function () {
            Route::get('/', [IssuanceController::class, 'index'])->name('index');
            Route::match(['GET', 'POST'], '/lookup', [IssuanceController::class, 'lookup'])->name('lookup');
            Route::post('/{voucher}/link-distribution', [IssuanceController::class, 'linkDistribution'])->name('link-distribution');
            Route::get('/{voucher}/link-distribution', function (\App\Models\Voucher $voucher) {
                return redirect()->route('admin.issuance.lookup', ['search' => $voucher->collection_code ?? $voucher->voucher_number]);
            })->name('link-distribution.get');
            Route::post('/{voucher}/collect', [IssuanceController::class, 'collect'])->name('collect');
            Route::get('/{voucher}/collect', function (\App\Models\Voucher $voucher) {
                return redirect()->route('admin.issuance.lookup', ['search' => $voucher->collection_code ?? $voucher->voucher_number]);
            })->name('collect.get');
        });
    });

    // --- Support (super_admin + customer_support) ---
    Route::middleware('role:super_admin,customer_support')->group(function () {
        // Support Tickets
        Route::prefix('support')->name('admin.support.')->group(function () {
            Route::get('/', [SupportController::class, 'index'])->name('index');
            Route::get('/{ticket}', [SupportController::class, 'show'])->name('show');
            Route::post('/{ticket}/reply', [SupportController::class, 'reply'])->name('reply');
            Route::post('/{ticket}/assign', [SupportController::class, 'assign'])->name('assign');
            Route::post('/{ticket}/resolve', [SupportController::class, 'resolve'])->name('resolve');
            Route::post('/{ticket}/close', [SupportController::class, 'close'])->name('close');
        });

        // Incident Management
        Route::prefix('incidents')->name('admin.incidents.')->group(function () {
            Route::get('/', [IncidentController::class, 'index'])->name('index');
            Route::get('/create', [IncidentController::class, 'create'])->name('create');
            Route::post('/', [IncidentController::class, 'store'])->name('store');
            Route::get('/{incident}', [IncidentController::class, 'show'])->name('show');
            Route::get('/{incident}/edit', [IncidentController::class, 'edit'])->name('edit');
            Route::put('/{incident}', [IncidentController::class, 'update'])->name('update');
            Route::delete('/{incident}', [IncidentController::class, 'destroy'])->name('destroy');
            Route::post('/{incident}/assign', [IncidentController::class, 'assign'])->name('assign');
            Route::post('/{incident}/escalate', [IncidentController::class, 'escalate'])->name('escalate');
            Route::post('/escalations/{escalation}/acknowledge', [IncidentController::class, 'acknowledgeEscalation'])->name('escalation.acknowledge');
            Route::post('/{incident}/resolve', [IncidentController::class, 'resolve'])->name('resolve');
            Route::post('/{incident}/close', [IncidentController::class, 'close'])->name('close');
            Route::post('/{incident}/reopen', [IncidentController::class, 'reopen'])->name('reopen');
            Route::post('/{incident}/comment', [IncidentController::class, 'addComment'])->name('comment');
        });
    });

    // --- Super Admin only ---
    Route::middleware('role:super_admin')->group(function () {
        // Payment Management
        Route::prefix('payments')->name('admin.payments.')->group(function () {
            Route::get('/', [PaymentController::class, 'index'])->name('index');
            Route::get('/export', [PaymentController::class, 'export'])->name('export');
            Route::get('/{payment}', [PaymentController::class, 'show'])->name('show');
            Route::post('/{payment}/verify', [PaymentController::class, 'verify'])->name('verify');
        });

        // Settings
        Route::prefix('settings')->name('admin.settings.')->group(function () {
            Route::get('/', [SettingController::class, 'index'])->name('index');
            Route::post('/', [SettingController::class, 'update'])->name('update');
            Route::post('/role-permissions', [SettingController::class, 'updateRolePermissions'])->name('update-role-permissions');
            Route::post('/logo', [SettingController::class, 'updateLogo'])->name('update-logo');
            Route::post('/logo/delete', [SettingController::class, 'deleteLogo'])->name('delete-logo');
            Route::post('/favicon', [SettingController::class, 'updateFavicon'])->name('update-favicon');
            Route::post('/favicon/delete', [SettingController::class, 'deleteFavicon'])->name('delete-favicon');
            Route::post('/service-charge', [ServiceChargeSettingsController::class, 'update'])->name('service-charge.update');
        });

        // Payment Settings (method availability + bank transfer account)
        Route::prefix('payment-settings')->name('admin.payment-settings.')->group(function () {
            Route::get('/', [PaymentSettingsController::class, 'index'])->name('index');
            Route::post('/methods', [PaymentSettingsController::class, 'updateMethods'])->name('methods');
            Route::post('/bank-transfer', [PaymentSettingsController::class, 'saveBankTransfer'])->name('bank-transfer');
            Route::get('/preview', [PaymentSettingsController::class, 'preview'])->name('preview');
        });

        // Page Content Management
        Route::prefix('page-contents')->name('admin.page-contents.')->group(function () {
            Route::get('/', [PageContentController::class, 'index'])->name('index');
            Route::get('/{page}/edit', [PageContentController::class, 'edit'])->name('edit');
            Route::put('/{page}', [PageContentController::class, 'update'])->name('update');
            Route::put('/{page}/toggle', [PageContentController::class, 'toggle'])->name('toggle');
            Route::post('/seed', [PageContentController::class, 'seed'])->name('seed');
        });

        // Team Members
        Route::prefix('team-members')->name('admin.team-members.')->group(function () {
            Route::get('/', [TeamMemberController::class, 'index'])->name('index');
            Route::get('/create', [TeamMemberController::class, 'create'])->name('create');
            Route::post('/', [TeamMemberController::class, 'store'])->name('store');
            Route::get('/{team_member}/edit', [TeamMemberController::class, 'edit'])->name('edit');
            Route::put('/{team_member}', [TeamMemberController::class, 'update'])->name('update');
            Route::put('/{team_member}/toggle', [TeamMemberController::class, 'toggle'])->name('toggle');
            Route::delete('/{team_member}', [TeamMemberController::class, 'destroy'])->name('destroy');
        });

        // Blog Posts
        Route::prefix('posts')->name('admin.posts.')->group(function () {
            Route::get('/', [PostController::class, 'index'])->name('index');
            Route::get('/create', [PostController::class, 'create'])->name('create');
            Route::post('/', [PostController::class, 'store'])->name('store');
            Route::get('/{post}/edit', [PostController::class, 'edit'])->name('edit');
            Route::put('/{post}', [PostController::class, 'update'])->name('update');
            Route::delete('/{post}', [PostController::class, 'destroy'])->name('destroy');
        });

        // Reports (store reporting)
        Route::prefix('reports')->name('admin.reports.')->group(function () {
            Route::get('/', [MarketplaceReportController::class, 'overview'])->name('overview');
            Route::get('/sales', [MarketplaceReportController::class, 'sales'])->name('sales');
            Route::get('/customers', [MarketplaceReportController::class, 'customers'])->name('customers');
            Route::get('/products', [MarketplaceReportController::class, 'products'])->name('products');
            Route::get('/vendors', [MarketplaceReportController::class, 'vendors'])->name('vendors');
            Route::get('/payouts', [MarketplaceReportController::class, 'payouts'])->name('payouts');
            Route::get('/service-charge-revenue', [ServiceChargeReportController::class, 'index'])->name('service-charge-revenue');
            Route::get('/service-charge-revenue/export/{format}', [ServiceChargeReportController::class, 'export'])
                ->whereIn('format', ['csv', 'xlsx', 'pdf'])
                ->name('service-charge-revenue.export');
        });

        // Membership Tiers Management
        // Declared before the resource so "pricing" is not swallowed by {membership_tier}.
        Route::get('membership-tiers/pricing', [MembershipTierController::class, 'getPricing'])->name('admin.membership-tiers.pricing');
        Route::resource('membership-tiers', MembershipTierController::class, ['as' => 'admin']);
        Route::post('membership-tiers/{membershipTier}/toggle-status', [MembershipTierController::class, 'toggleStatus'])->name('admin.membership-tiers.toggle-status');
        Route::get('membership-tiers/{membershipTier}/members', [MembershipTierController::class, 'members'])->name('admin.membership-tiers.members');
        Route::get('membership-tiers/{membershipTier}/unions', [MembershipTierController::class, 'unions'])->name('admin.membership-tiers.unions');

        // Manual Payments Management
        Route::prefix('manual-payments')->name('admin.manual-payments.')->group(function () {
            Route::get('/', [ManualPaymentController::class, 'index'])->name('index');
            Route::get('/{manualPayment}', [ManualPaymentController::class, 'show'])->name('show');
            Route::get('/{manualPayment}/verify', [ManualPaymentController::class, 'verifyForm'])->name('verify.form');
            Route::post('/{manualPayment}/verify', [ManualPaymentController::class, 'verify'])->name('verify');
        });

        // Bank Accounts Management
        Route::prefix('bank-accounts')->name('admin.bank-accounts.')->group(function () {
            Route::get('/', [ManualPaymentController::class, 'bankAccounts'])->name('index');
            Route::post('/', [ManualPaymentController::class, 'storeBankAccount'])->name('store');
            Route::put('/{bankAccount}', [ManualPaymentController::class, 'updateBankAccount'])->name('update');
            Route::delete('/{bankAccount}', [ManualPaymentController::class, 'deleteBankAccount'])->name('destroy');
        });

        // Packaging Image Research & Verification
        Route::prefix('image-research')->name('admin.image-research.')->group(function () {
            Route::get('/', [ImageResearchController::class, 'index'])->name('index');
            Route::post('/audit', [ImageResearchController::class, 'audit'])->name('audit');
            Route::get('/{research}', [ImageResearchController::class, 'show'])->name('show');
            Route::post('/{research}/research', [ImageResearchController::class, 'research'])->name('research');
            Route::post('/{research}/verify', [ImageResearchController::class, 'verify'])->name('verify');
            Route::post('/{research}/reject', [ImageResearchController::class, 'reject'])->name('reject');
            Route::post('/{research}/download', [ImageResearchController::class, 'download'])->name('download');
            Route::post('/{research}/upload', [ImageResearchController::class, 'upload'])->name('upload');
        });

        // Vouchers Management
        Route::prefix('vouchers')->name('admin.vouchers.')->group(function () {
            Route::get('/', [ManualPaymentController::class, 'vouchers'])->name('index');
            Route::post('/', [ManualPaymentController::class, 'issueVoucher'])->name('store');
            Route::get('/{voucher}', [ManualPaymentController::class, 'showVoucher'])->name('show');
            Route::post('/{voucher}/issue', [ManualPaymentController::class, 'markAsIssued'])->name('issue');
            Route::post('/{voucher}/collect', [ManualPaymentController::class, 'collectVoucher'])->name('collect');
        });

        // Branches Management
        Route::resource('branches', BranchController::class, ['as' => 'admin']);

        // Departments Management
        Route::resource('departments', DepartmentController::class, ['as' => 'admin']);
        Route::get('departments-by-branch/{branch}', [DepartmentController::class, 'getByBranch'])->name('admin.departments.by-branch');

        // Staff Management
        Route::resource('staff', StaffController::class, ['as' => 'admin']);

        // Food Loans Management
        Route::prefix('food-loans')->name('admin.food-loans.')->group(function () {
            Route::get('/', [FoodLoanController::class, 'index'])->name('index');
            Route::get('/eligibility-rules', [FoodLoanController::class, 'eligibilityRules'])->name('eligibility-rules');
            Route::post('/eligibility-rules/batch', [FoodLoanController::class, 'updateBatchRules'])->name('eligibility-rules.batch');
            Route::post('/eligibility-rules/{ruleKey}', [FoodLoanController::class, 'updateEligibilityRule'])->name('eligibility-rules.update');
            Route::post('/eligibility-rules/{ruleKey}/toggle', [FoodLoanController::class, 'toggleRule'])->name('eligibility-rules.toggle');
            Route::post('/check-eligibility', [FoodLoanController::class, 'checkEligibility'])->name('check-eligibility');
            Route::post('/{foodLoan}/approve', [FoodLoanController::class, 'approve'])->name('approve');
            Route::post('/{foodLoan}/disburse', [FoodLoanController::class, 'disburse'])->name('disburse');
            Route::post('/{foodLoan}/reject', [FoodLoanController::class, 'reject'])->name('reject');
            Route::patch('/repayments/{repayment}', [FoodLoanController::class, 'updateRepayment'])->name('repayments.update');
            Route::get('/{foodLoan}', [FoodLoanController::class, 'show'])->name('show');
        });

        // Food Assistance Plan Tiers
        Route::prefix('food-assistance-tiers')->name('admin.food-assistance-tiers.')->group(function () {
            Route::get('/', [FoodAssistancePlanTierController::class, 'index'])->name('index');
            Route::get('/create', [FoodAssistancePlanTierController::class, 'create'])->name('create');
            Route::post('/', [FoodAssistancePlanTierController::class, 'store'])->name('store');
            Route::get('/{tier}/edit', [FoodAssistancePlanTierController::class, 'edit'])->name('edit');
            Route::put('/{tier}', [FoodAssistancePlanTierController::class, 'update'])->name('update');
            Route::delete('/{tier}', [FoodAssistancePlanTierController::class, 'destroy'])->name('destroy');
        });

        // Food Assistance Plans
        Route::prefix('food-assistance')->name('admin.food-assistance.')->group(function () {
            Route::get('/', [FoodAssistanceController::class, 'index'])->name('index');
            Route::get('/{assistancePlan}', [FoodAssistanceController::class, 'show'])->name('show');
            Route::post('/{assistancePlan}/approve', [FoodAssistanceController::class, 'approve'])->name('approve');
            Route::post('/{assistancePlan}/mark-collected', [FoodAssistanceController::class, 'markCollected'])->name('mark-collected');
            Route::post('/{assistancePlan}/complete', [FoodAssistanceController::class, 'markCompleted'])->name('complete');
            Route::post('/{assistancePlan}/cancel', [FoodAssistanceController::class, 'cancel'])->name('cancel');
        });

        // Food Support Plans
        Route::prefix('food-support')->name('admin.food-support.')->group(function () {
            Route::get('/', [FoodSupportController::class, 'index'])->name('index');
            Route::get('/{supportPlan}', [FoodSupportController::class, 'show'])->name('show');
            Route::post('/{supportPlan}/mark-matured', [FoodSupportController::class, 'markMatured'])->name('mark-matured');
            Route::post('/{supportPlan}/withdraw', [FoodSupportController::class, 'processWithdrawal'])->name('withdraw');
            Route::post('/{supportPlan}/cancel', [FoodSupportController::class, 'cancel'])->name('cancel');
        });

        // Marketplace Management (super_admin + inventory_manager + operations)
        Route::prefix('marketplace')->name('admin.marketplace.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'dashboard'])->name('dashboard');
            Route::get('/reports', [MarketplaceReportController::class, 'sales'])->name('reports');
            Route::get('/audit-logs', [\App\Http\Controllers\Admin\MarketplaceController::class, 'auditLogs'])->name('audit-logs.index');

            // Bulk Product Price Update (CSV / XML)
            Route::prefix('price-imports')->name('price-imports.')->group(function () {
                Route::get('/', [ProductPriceImportController::class, 'index'])->name('index');
                Route::post('/', [ProductPriceImportController::class, 'store'])->name('store');
                Route::get('/template/{format}', [ProductPriceImportController::class, 'template'])->name('template');
                Route::get('/{batch}', [ProductPriceImportController::class, 'show'])->name('show');
                Route::post('/{batch}/apply', [ProductPriceImportController::class, 'apply'])->name('apply');
                Route::post('/{batch}/rollback', [ProductPriceImportController::class, 'rollback'])->name('rollback');
                Route::get('/{batch}/status', [ProductPriceImportController::class, 'status'])->name('status');
                Route::get('/{batch}/export/{type}', [ProductPriceImportController::class, 'export'])->name('export');
            });

            // Products
            Route::prefix('products')->name('products.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'products'])->name('index');
                Route::get('/{product}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'productShow'])->name('show');
                Route::get('/{product}/edit', [\App\Http\Controllers\Admin\MarketplaceController::class, 'productEdit'])->name('edit');
                Route::put('/{product}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'productUpdate'])->name('update');
                Route::post('/{product}/state-prices', [\App\Http\Controllers\Admin\MarketplaceController::class, 'productStatePricesUpdate'])->name('state-prices');
                Route::post('/{product}/toggle', [\App\Http\Controllers\Admin\MarketplaceController::class, 'productToggle'])->name('toggle');
                Route::post('/{product}/approve', [\App\Http\Controllers\Admin\MarketplaceController::class, 'productApprove'])->name('approve');
                Route::post('/{product}/reject', [\App\Http\Controllers\Admin\MarketplaceController::class, 'productReject'])->name('reject');
            });

            // Vendors
            Route::prefix('vendors')->name('vendors.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'vendors'])->name('index');
                Route::get('/{vendor}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'vendorShow'])->name('show');
                Route::post('/{vendor}/status', [\App\Http\Controllers\Admin\MarketplaceController::class, 'vendorUpdateStatus'])->name('status');
                Route::post('/{vendor}/commission', [\App\Http\Controllers\Admin\MarketplaceController::class, 'vendorUpdateCommission'])->name('commission');
            });

            // Vendor Payouts
            Route::prefix('payouts')->name('payouts.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'payouts'])->name('index');
                Route::get('/{payout}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'payoutShow'])->name('show');
                Route::post('/{payout}/approve', [\App\Http\Controllers\Admin\MarketplaceController::class, 'payoutApprove'])->name('approve');
                Route::post('/{payout}/process', [\App\Http\Controllers\Admin\MarketplaceController::class, 'payoutProcess'])->name('process');
                Route::post('/{payout}/mark-paid', [\App\Http\Controllers\Admin\MarketplaceController::class, 'payoutMarkPaid'])->name('mark-paid');
                Route::post('/{payout}/reject', [\App\Http\Controllers\Admin\MarketplaceController::class, 'payoutReject'])->name('reject');
            });

            // Orders
            Route::prefix('orders')->name('orders.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'orders'])->name('index');
                Route::get('/{order}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'orderShow'])->name('show');
                Route::post('/{order}/status', [\App\Http\Controllers\Admin\MarketplaceController::class, 'orderUpdateStatus'])->name('status');
            });

            // Categories
            Route::prefix('categories')->name('categories.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'categories'])->name('index');
                Route::post('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'categoryStore'])->name('store');
                Route::put('/{category}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'categoryUpdate'])->name('update');
            });

            // Brands
            Route::prefix('brands')->name('brands.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'brands'])->name('index');
                Route::post('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'brandStore'])->name('store');
                Route::put('/{brand}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'brandUpdate'])->name('update');
            });

            // Coupons
            Route::prefix('coupons')->name('coupons.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'coupons'])->name('index');
                Route::post('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'couponStore'])->name('store');
                Route::put('/{coupon}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'couponUpdate'])->name('update');
            });

            // Flash Sales
            Route::prefix('flash-sales')->name('flash-sales.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'flashSales'])->name('index');
                Route::post('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'flashSaleStore'])->name('store');
                Route::get('/{flashSale}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'flashSaleShow'])->name('show');
                Route::post('/{flashSale}/toggle', [\App\Http\Controllers\Admin\MarketplaceController::class, 'flashSaleToggle'])->name('toggle');
                Route::post('/{flashSale}/items', [\App\Http\Controllers\Admin\MarketplaceController::class, 'flashSaleAddItem'])->name('add-item');
                Route::delete('/items/{item}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'flashSaleRemoveItem'])->name('remove-item');
            });

            // Reviews
            Route::prefix('reviews')->name('reviews.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'reviews'])->name('index');
                Route::post('/{review}/toggle', [\App\Http\Controllers\Admin\MarketplaceController::class, 'reviewToggle'])->name('toggle');
            });

            // Delivery Zones
            Route::prefix('delivery-zones')->name('delivery-zones.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'deliveryZones'])->name('index');
                Route::post('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'deliveryZoneStore'])->name('store');
                Route::put('/{zone}', [\App\Http\Controllers\Admin\MarketplaceController::class, 'deliveryZoneUpdate'])->name('update');
            });

            // Bulk Orders
            Route::prefix('bulk-orders')->name('bulk-orders.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'bulkOrders'])->name('index');
                Route::post('/{bulkOrder}/status', [\App\Http\Controllers\Admin\MarketplaceController::class, 'bulkOrderUpdateStatus'])->name('status');
            });

            // Wallet Transactions
            Route::prefix('wallet-transactions')->name('wallet-transactions.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\MarketplaceController::class, 'walletTransactions'])->name('index');
            });
        });
    });
});

// routes/web.php
// Add this line to include admin routes

// Existing routes...
