<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\ManualInvoicePublicController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\User\PaymentController as UserPaymentController;
use Illuminate\Support\Facades\Route;

// Public marketing website.
Route::view('/', 'landing')->name('landing');
Route::view('/gallery', 'gallery')->name('gallery');
Route::view('/team', 'team')->name('team');
Route::view('/sponsor', 'sponsor')->name('sponsor');
Route::view('/supplier', 'supplier')->name('supplier');
Route::view('/rider', 'rider')->name('rider');
Route::get('/blog', [BlogController::class, 'index'])->name('blog');
Route::get('/blog_details/{slug?}', [BlogController::class, 'show'])->name('blog_details');
Route::view('/csr', 'csr')->name('csr');
Route::view('/franchise', 'franchice')->name('franchise');
Route::view('/franchice', 'franchice');

// Informational / legal pages
foreach ([
    'privacy' => 'pages.privacy',
    'terms' => 'pages.terms',
    'cookies' => 'pages.cookies',
    'compliance' => 'pages.compliance',
    'help' => 'pages.help',
    'faq' => 'pages.faq',
    'community' => 'pages.community',
    'affiliate' => 'pages.affiliate',
] as $path => $name) {
    Route::view('/'.$path, 'pages.info', ['page' => $path])->name($name);
}

// Sitemap and crawler rules.
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/robots.txt', [RobotsController::class, 'index'])->name('robots');

// Landing page forms.
Route::post('/sponsor', [LandingController::class, 'sponsor'])->name('landing.sponsor');
Route::post('/supplier', [LandingController::class, 'supplier'])->name('landing.supplier');
Route::post('/rider', [LandingController::class, 'rider'])->name('landing.rider');
Route::post('/contact', [LandingController::class, 'contact'])->name('landing.contact');
Route::post('/newsletter', [LandingController::class, 'newsletter'])->name('landing.newsletter');

// Guest Routes (Not authenticated)
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])->name('register.post');

    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.post');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

// Logout (accessible to authenticated users)
Route::match(['GET', 'POST'], '/logout', [LoginController::class, 'logout'])->name('logout');

// Auth helpers retained for the shared account layout.
Route::middleware('auth')->group(function () {
    Route::get('/verify-email', fn () => redirect()->route('dashboard'))->name('verification.notice');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');
});

// Payment gateway callbacks and webhooks (public).
Route::get('/payment/callback', [UserPaymentController::class, 'handleCallback'])->name('payment.callback');
Route::post('/paystack/webhook', [UserPaymentController::class, 'handleWebhook'])->name('paystack.webhook');
Route::post('/flutterwave/webhook', [UserPaymentController::class, 'handleFlutterwaveWebhook'])->name('flutterwave.webhook');
Route::post('/mono/webhook', [UserPaymentController::class, 'handleMonoWebhook'])->name('mono.webhook');

// Customer home.
Route::middleware(['auth', 'membership'])->group(function () {
    Route::get('/dashboard', fn () => redirect()->route('account.dashboard'))->name('dashboard');
});

// Serve logo/favicon files from uploads/ or storage/app/public/ (no symlink needed)
Route::get('/serve-logo/{path}', function (string $path) {
    $file = public_path('uploads/'.$path);
    if (file_exists($file)) {
        return response()->file($file);
    }
    $file = storage_path('app/public/'.$path);
    if (file_exists($file)) {
        return response()->file($file);
    }
    abort(404);
})->where('path', '.*');

// Customer-facing manual invoice. Access is granted only by a signed URL that
// expires after 30 days; the URL carries a random token, never customer data.
Route::middleware('signed')->prefix('invoices')->name('manual-invoices.public.')->group(function () {
    Route::get('/{token}', [ManualInvoicePublicController::class, 'show'])->name('show');
    Route::get('/{token}/pdf', [ManualInvoicePublicController::class, 'pdf'])->name('pdf');
});

// Customer marketplace account area.
require __DIR__.'/account.php';

// Vendor Centre.
require __DIR__.'/vendor.php';

// Marketplace storefront, cart, checkout, orders and wallet.
require __DIR__.'/marketplace.php';

// Admin routes - prefix with /admin
Route::prefix('admin')->group(base_path('routes/admin.php'));

require __DIR__.'/auth.php';
