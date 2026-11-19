<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\PaymentService;
use App\Services\Images\BingImageSearchProvider;
use App\Services\Images\CatalogueImageSearchProvider;
use App\Services\Images\Contracts\ImageSearchProvider;
use App\Services\Images\NullImageSearchProvider;
use App\Services\Images\SerpApiImageSearchProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register services as singletons
        $this->app->singleton(PaymentService::class);

        // Approved image-search API used by the packaging research workflow.
        // With no key configured it degrades to manual mode instead of scraping.
        $this->app->singleton(ImageSearchProvider::class, function () {
            return match (strtolower((string) config('image_research.provider'))) {
                'serpapi' => new SerpApiImageSearchProvider(
                    config('image_research.serpapi.key'),
                    (string) config('image_research.serpapi.endpoint'),
                    (string) config('image_research.serpapi.engine'),
                ),
                'bing' => new BingImageSearchProvider(
                    config('image_research.bing.key'),
                    (string) config('image_research.bing.endpoint'),
                ),
                'catalogue' => new CatalogueImageSearchProvider(
                    path: (string) config('image_research.catalogue.path'),
                    sourceSite: (string) config('image_research.catalogue.source_site'),
                ),
                default => new NullImageSearchProvider,
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Service charge revenue recognition follows the order lifecycle.
        \App\Models\Marketplace\Order::observe(\App\Observers\OrderServiceChargeObserver::class);
        \App\Models\Marketplace\OrderItem::observe(\App\Observers\OrderItemServiceChargeObserver::class);

        // Share the signed-in customer's saved product ids with every product
        // card. Resolved once per request rather than per card, which would be
        // an N+1 across product listings (a 40-item grid issued 40 queries).
        \Illuminate\Support\Facades\View::composer('marketplace.partials.product-card', function ($view) {
            static $ids = null;

            if ($ids === null) {
                $ids = auth()->check()
                    ? \App\Models\Marketplace\SavedProduct::where('user_id', auth()->id())
                        ->pluck('product_id')
                        ->all()
                    : [];
            }

            $view->with('savedProductIds', $ids);
        });

        // Always provide a live cart count to the marketplace layout header,
        // regardless of which controller rendered the view. Several listing
        // controllers (shop, category, brand, search, vendors…) never pass
        // $cartCount, so the badge fell back to `{{ $cartCount ?? 0 }}` and
        // only showed the true count after visiting a page whose controller
        // did pass it. Sharing it here keeps the badge accurate everywhere.
        \Illuminate\Support\Facades\View::composer('marketplace.layouts.app', function ($view) {
            $user = auth()->user();

            $view->with(
                'cartCount',
                $user ? app(\App\Services\Marketplace\CartService::class)->getCartCount($user) : 0
            );
        });
    }
}
