<?php

// routes/admin.php
// Marketplace-only administration routes.

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ImageResearchController;
use App\Http\Controllers\Admin\ManualInvoiceController;
use App\Http\Controllers\Admin\ManualInvoicePaymentController;
use App\Http\Controllers\Admin\ManualInvoiceReportController;
use App\Http\Controllers\Admin\ManualPaymentController;
use App\Http\Controllers\Admin\MarketplaceController;
use App\Http\Controllers\Admin\MarketplaceReportController;
use App\Http\Controllers\Admin\PageContentController;
use App\Http\Controllers\Admin\PartnerController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\ProductPriceImportController;
use App\Http\Controllers\Admin\ServiceChargeReportController;
use App\Http\Controllers\Admin\ServiceChargeSettingsController;
use App\Http\Controllers\Admin\StallionLogisticsController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TeamMemberController;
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

    Route::middleware('role:super_admin')->group(function () {
        // Application settings used by the marketplace (name, logo, favicon).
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

        // Checkout payment methods and bank-transfer details.
        Route::prefix('payment-settings')->name('admin.payment-settings.')->group(function () {
            Route::get('/', [PaymentSettingsController::class, 'index'])->name('index');
            Route::post('/methods', [PaymentSettingsController::class, 'updateMethods'])->name('methods');
            Route::post('/bank-transfer', [PaymentSettingsController::class, 'saveBankTransfer'])->name('bank-transfer');
            Route::get('/preview', [PaymentSettingsController::class, 'preview'])->name('preview');
        });

        // Bank-transfer verification for marketplace orders and wallet top-ups.
        Route::prefix('manual-payments')->name('admin.manual-payments.')->group(function () {
            Route::get('/', [ManualPaymentController::class, 'index'])->name('index');
            Route::get('/{manualPayment}', [ManualPaymentController::class, 'show'])->name('show');
            Route::get('/{manualPayment}/verify', [ManualPaymentController::class, 'verifyForm'])->name('verify.form');
            Route::post('/{manualPayment}/verify', [ManualPaymentController::class, 'verify'])->name('verify');
        });

        Route::prefix('bank-accounts')->name('admin.bank-accounts.')->group(function () {
            Route::get('/', [ManualPaymentController::class, 'bankAccounts'])->name('index');
            Route::post('/', [ManualPaymentController::class, 'storeBankAccount'])->name('store');
            Route::put('/{bankAccount}', [ManualPaymentController::class, 'updateBankAccount'])->name('update');
            Route::delete('/{bankAccount}', [ManualPaymentController::class, 'deleteBankAccount'])->name('destroy');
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

        // Store reporting.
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

        // Catalogue image research & verification.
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

        // Marketplace management.
        Route::prefix('marketplace')->name('admin.marketplace.')->group(function () {
            Route::get('/', [MarketplaceController::class, 'dashboard'])->name('dashboard');
            Route::get('/reports', [MarketplaceReportController::class, 'sales'])->name('reports');
            Route::get('/audit-logs', [MarketplaceController::class, 'auditLogs'])->name('audit-logs.index');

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
                Route::get('/', [MarketplaceController::class, 'products'])->name('index');
                Route::get('/{product}', [MarketplaceController::class, 'productShow'])->name('show');
                Route::get('/{product}/edit', [MarketplaceController::class, 'productEdit'])->name('edit');
                Route::put('/{product}', [MarketplaceController::class, 'productUpdate'])->name('update');
                Route::post('/{product}/state-prices', [MarketplaceController::class, 'productStatePricesUpdate'])->name('state-prices');
                Route::post('/{product}/toggle', [MarketplaceController::class, 'productToggle'])->name('toggle');
                Route::post('/{product}/approve', [MarketplaceController::class, 'productApprove'])->name('approve');
                Route::post('/{product}/reject', [MarketplaceController::class, 'productReject'])->name('reject');
                Route::delete('/{product}/images/{image}', [MarketplaceController::class, 'productImageDestroy'])->name('images.destroy');
                Route::post('/{product}/images/{image}/primary', [MarketplaceController::class, 'productImageMakePrimary'])->name('images.primary');
            });

            // Vendors
            Route::prefix('vendors')->name('vendors.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'vendors'])->name('index');
                Route::get('/{vendor}', [MarketplaceController::class, 'vendorShow'])->name('show');
                Route::post('/{vendor}/status', [MarketplaceController::class, 'vendorUpdateStatus'])->name('status');
                Route::post('/{vendor}/commission', [MarketplaceController::class, 'vendorUpdateCommission'])->name('commission');
                Route::post('/{vendor}/stallion', [MarketplaceController::class, 'vendorUpdateStallion'])->name('stallion');
            });

            // Vendor Payouts
            Route::prefix('payouts')->name('payouts.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'payouts'])->name('index');
                Route::get('/{payout}', [MarketplaceController::class, 'payoutShow'])->name('show');
                Route::post('/{payout}/approve', [MarketplaceController::class, 'payoutApprove'])->name('approve');
                Route::post('/{payout}/process', [MarketplaceController::class, 'payoutProcess'])->name('process');
                Route::post('/{payout}/mark-paid', [MarketplaceController::class, 'payoutMarkPaid'])->name('mark-paid');
                Route::post('/{payout}/reject', [MarketplaceController::class, 'payoutReject'])->name('reject');
            });

            // Orders
            Route::prefix('orders')->name('orders.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'orders'])->name('index');
                Route::get('/{order}', [MarketplaceController::class, 'orderShow'])->name('show');
                Route::post('/{order}/status', [MarketplaceController::class, 'orderUpdateStatus'])->name('status');
            });

            // Categories
            Route::prefix('categories')->name('categories.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'categories'])->name('index');
                Route::post('/', [MarketplaceController::class, 'categoryStore'])->name('store');
                Route::put('/{category}', [MarketplaceController::class, 'categoryUpdate'])->name('update');
            });

            // Brands
            Route::prefix('brands')->name('brands.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'brands'])->name('index');
                Route::post('/', [MarketplaceController::class, 'brandStore'])->name('store');
                Route::put('/{brand}', [MarketplaceController::class, 'brandUpdate'])->name('update');
            });

            // Partners (public "Our Partners" section)
            Route::prefix('partners')->name('partners.')->group(function () {
                Route::get('/', [PartnerController::class, 'index'])->name('index');
                Route::post('/', [PartnerController::class, 'store'])->name('store');
                Route::put('/{partner}', [PartnerController::class, 'update'])->name('update');
                Route::delete('/{partner}', [PartnerController::class, 'destroy'])->name('destroy');
            });

            // Coupons
            Route::prefix('coupons')->name('coupons.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'coupons'])->name('index');
                Route::post('/', [MarketplaceController::class, 'couponStore'])->name('store');
                Route::put('/{coupon}', [MarketplaceController::class, 'couponUpdate'])->name('update');
            });

            // Flash Sales
            Route::prefix('flash-sales')->name('flash-sales.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'flashSales'])->name('index');
                Route::post('/', [MarketplaceController::class, 'flashSaleStore'])->name('store');
                Route::get('/{flashSale}', [MarketplaceController::class, 'flashSaleShow'])->name('show');
                Route::post('/{flashSale}/toggle', [MarketplaceController::class, 'flashSaleToggle'])->name('toggle');
                Route::post('/{flashSale}/items', [MarketplaceController::class, 'flashSaleAddItem'])->name('add-item');
                Route::delete('/items/{item}', [MarketplaceController::class, 'flashSaleRemoveItem'])->name('remove-item');
            });

            // Reviews
            Route::prefix('reviews')->name('reviews.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'reviews'])->name('index');
                Route::post('/{review}/toggle', [MarketplaceController::class, 'reviewToggle'])->name('toggle');
            });

            // Delivery Zones
            Route::prefix('delivery-zones')->name('delivery-zones.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'deliveryZones'])->name('index');
                Route::post('/', [MarketplaceController::class, 'deliveryZoneStore'])->name('store');
                Route::put('/{zone}', [MarketplaceController::class, 'deliveryZoneUpdate'])->name('update');
            });

            // Stallion King Logistics rate card, mappings and vendor settings.
            Route::prefix('logistics')->name('logistics.')->group(function () {
                Route::get('/', [StallionLogisticsController::class, 'index'])->name('index');
                Route::post('/settings', [StallionLogisticsController::class, 'updateSettings'])->name('settings');
                Route::post('/zone-delivery/toggle', [StallionLogisticsController::class, 'toggleZoneDelivery'])->name('zone-delivery.toggle');
                Route::post('/pickups', [StallionLogisticsController::class, 'storePickup'])->name('pickups.store');
                Route::post('/pickups/{pickup}/toggle', [StallionLogisticsController::class, 'togglePickup'])->name('pickups.toggle');
                Route::post('/axes', [StallionLogisticsController::class, 'storeAxis'])->name('axes.store');
                Route::post('/axes/{axis}/toggle', [StallionLogisticsController::class, 'toggleAxis'])->name('axes.toggle');
                Route::post('/axes/{axis}/neighborhoods', [StallionLogisticsController::class, 'storeNeighborhood'])->name('neighborhoods.store');
                Route::delete('/neighborhoods/{neighborhood}', [StallionLogisticsController::class, 'destroyNeighborhood'])->name('neighborhoods.destroy');
                Route::post('/rates', [StallionLogisticsController::class, 'updateRates'])->name('rates.update');
            });

            // Bulk Orders
            Route::prefix('bulk-orders')->name('bulk-orders.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'bulkOrders'])->name('index');
                Route::post('/{bulkOrder}/status', [MarketplaceController::class, 'bulkOrderUpdateStatus'])->name('status');
            });

            // Wallet Transactions
            Route::prefix('wallet-transactions')->name('wallet-transactions.')->group(function () {
                Route::get('/', [MarketplaceController::class, 'walletTransactions'])->name('index');
            });
        });
    });

    // --- Manual (offline) invoices ---
    // Deliberately outside the super_admin role group so a sales_officer can
    // use the module through granular manual_invoice_* permissions. These
    // invoices never create marketplace orders or touch stock. The service
    // charge is embedded in line prices and is never a separate document row.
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
});
