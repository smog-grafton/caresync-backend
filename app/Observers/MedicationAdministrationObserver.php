<?php

namespace App\Observers;

use App\Models\MedicationAdministration;
use App\Services\BillableEventService;

class MedicationAdministrationObserver
{
    protected BillableEventService $billableEventService;

    public function __construct(BillableEventService $billableEventService)
    {
        $this->billableEventService = $billableEventService;
    }

    /**
     * Handle the MedicationAdministration "created" event.
     */
    public function created(MedicationAdministration $medication): void
    {
        // Create billable event when medication is administered
        // Only if status is 'given' (not missed/refused)
        if ($medication->status === 'given') {
            $this->billableEventService->createFromMedication($medication);
        }
    }
}
