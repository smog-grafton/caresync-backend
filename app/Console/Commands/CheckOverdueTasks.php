<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class CheckOverdueTasks extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tasks:check-overdue';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check for overdue tasks and send notifications';

    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        parent::__construct();
        $this->notificationService = $notificationService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Checking for overdue tasks...');

        // Find tasks that are overdue (due_date < today and status is not completed/missed)
        $overdueTasks = Task::where('due_date', '<', Carbon::today())
            ->whereNotIn('status', ['completed', 'missed'])
            ->whereNotNull('assigned_user_id')
            ->with('assignedUser')
            ->get();

        $notifiedCount = 0;

        foreach ($overdueTasks as $task) {
            try {
                // Check if we already notified today (to avoid spam)
                $today = Carbon::today();
                $alreadyNotified = \App\Models\UserNotification::whereHas('notification', function($q) use ($task) {
                    $q->where('type', 'task_overdue')
                      ->whereRaw('JSON_EXTRACT(data, "$.entity_id") = ?', [$task->id]);
                })
                ->where('user_id', $task->assigned_user_id)
                ->whereDate('created_at', $today)
                ->exists();

                if (!$alreadyNotified && $task->assignedUser) {
                    $this->notificationService->notifyTaskOverdue(
                        $task->id,
                        $task->assigned_user_id,
                        null // System notification
                    );
                    $notifiedCount++;
                }
            } catch (\Exception $e) {
                Log::error("Failed to notify overdue task {$task->id}: " . $e->getMessage());
            }
        }

        $this->info("Notified {$notifiedCount} users about overdue tasks.");
        return 0;
    }
}
