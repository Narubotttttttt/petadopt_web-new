<?php

namespace App\Providers;

use App\Services\AdminNotificationService;
use Illuminate\Support\Facades\View;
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
        if (
            request()->header('x-forwarded-proto') === 'https'
            || str_contains((string) request()->header('host'), 'trycloudflare.com')
            || str_contains((string) request()->header('host'), 'vercel.app')
            || str_contains((string) request()->header('x-forwarded-host'), 'vercel.app')
        ) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        View::composer('layouts.navigation', function ($view) {
            if (auth()->check()) {
                $view->with('adminNotificationData', AdminNotificationService::getNotifications());
            } else {
                $view->with('adminNotificationData', ['notifications' => [], 'unread_count' => 0, 'counts' => ['all' => 0, 'checkins' => 0, 'overdue' => 0, 'requests' => 0]]);
            }
        });

        View::composer('components.sidebar', function ($view) {
            $hasNewAdoptions = !request()->routeIs('adoption-applications.*')
                && AdminNotificationService::getUnviewedAdoptionRequestsCount() > 0;
            $hasNewHealth = !request()->routeIs('health-welfare-updates.*')
                && !request()->routeIs('adopters.reports*')
                && AdminNotificationService::getUnviewedHealthWelfareUpdatesCount() > 0;

            $view->with('hasNewAdoptionRequests', $hasNewAdoptions);
            $view->with('hasNewHealthWelfareUpdates', $hasNewHealth);
            $view->with('pendingDedicationsCount', AdminNotificationService::getPendingDedicationsCount());
            $view->with('pendingVetProofsCount', AdminNotificationService::getPendingVetProofsCount());
        });
    }
}