<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Access\Permissions;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        // Queue internals expose job payloads, and a job can be started again from there, so access
        // follows the permission system rather than a hardcoded list of addresses, and takes a
        // permission that administers. Seeing how old the figures are is not one.
        Gate::define('viewHorizon', function (?User $user = null): bool {
            return $user !== null
                && ! $user->trashed()
                && $user->hasPermission(Permissions::ADMIN_MANAGE_SETTINGS);
        });
    }
}
