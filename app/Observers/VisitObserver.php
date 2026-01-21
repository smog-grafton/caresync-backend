<?php

namespace App\Observers;

use App\Models\Visit;
use App\Services\BillableEventService;

class VisitObserver
{
    protected BillableEventService $billableEventService;

    public function __construct(BillableEventService $billableEventService)
    {
        $this->billableEventService = $billableEventService;
    }

    /**
     * Handle the Visit "updated" event.
     */
    public function updated(Visit $visit): void
    {
        // Create billable event when visit is completed
        if ($visit->isDirty('status') && $visit->status === 'completed' && $visit->getOriginal('status') !== 'completed') {
            $this->billableEventService->createFromVisit($visit);
        }
    }
}
