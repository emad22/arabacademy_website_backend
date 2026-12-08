<?php

namespace App\Providers;

use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Course;
use App\Models\PostCategory;
use App\Observers\MenuItemObserver;
use App\Observers\LinkedMenuResourceObserver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Register model observers
        MenuItem::observe(MenuItemObserver::class);
        Page::observe(LinkedMenuResourceObserver::class);
        Course::observe(LinkedMenuResourceObserver::class);
        PostCategory::observe(LinkedMenuResourceObserver::class);

        // Super-admin bypass: passes ALL gate checks without needing explicit permissions.
        // Return null (not false) so other Gate::before callbacks can still run.
        Gate::before(function ($user, $ability) {
            if ($user->hasRole('super_admin')) {
                return true;
            }
            return null;
        });
    }
}
