<?php

namespace App\Observers;

use App\Models\Task;
use App\Services\BillableEventService;

class TaskObserver
{
    protected BillableEventService $billableEventService;

    public function __construct(BillableEventService $billableEventService)
    {
        $this->billableEventService = $billableEventService;
    }

    /**
     * Handle the Task "updated" event.
     */
    public function updated(Task $task): void
    {
        // Create billable event when task is completed
        if ($task->isDirty('status') && $task->status === 'completed' && $task->getOriginal('status') !== 'completed') {
            $this->billableEventService->createFromTask($task);
        }
    }
}
