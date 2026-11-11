<?php

namespace App\Providers;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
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
        Gate::before(fn (User $user) => $user->isSystemAdmin() ? true : null);

        // AppSetting caches values for the life of the process. Queue workers are
        // long-lived, so start every job with fresh settings (for example, the
        // postal address that broadcast emails put in their footer).
        Queue::before(fn () => AppSetting::clearCache());
    }
}
