<?php

namespace App\Observers;

use App\Models\Incident;
use App\Services\BillableEventService;

class IncidentObserver
{
    protected BillableEventService $billableEventService;

    public function __construct(BillableEventService $billableEventService)
    {
        $this->billableEventService = $billableEventService;
    }

    /**
     * Handle the Incident "created" event.
     */
    public function created(Incident $incident): void
    {
        // Create billable event when incident is reported
        // Only for high/critical severity if configured
        $this->billableEventService->createFromIncident($incident);
    }
}
