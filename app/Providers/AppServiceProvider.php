<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\Visit;
use App\Models\Incident;
use App\Models\Task;
use App\Models\MedicationAdministration;
use App\Observers\VisitObserver;
use App\Observers\IncidentObserver;
use App\Observers\TaskObserver;
use App\Observers\MedicationAdministrationObserver;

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
        // Register observers for care-driven billing automation
        Visit::observe(VisitObserver::class);
        Incident::observe(IncidentObserver::class);
        Task::observe(TaskObserver::class);
        MedicationAdministration::observe(MedicationAdministrationObserver::class);
    }
}
