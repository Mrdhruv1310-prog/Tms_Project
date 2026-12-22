<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Services\RecurringTaskService;
use App\Services\TaskNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ProcessRecurringAndRemindersCommand extends Command
{
    protected $signature = 'tasks:process-schedules';
    protected $description = 'Generate recurring tasks (daily/weekly/monthly), send reminder emails, and send due date alerts';

    public function handle(
        RecurringTaskService $recurringTaskService,
        TaskNotificationService $notificationService
    ): int {
        $now = now();

        // 1. Daily / Weekly / Monthly recurring tasks generate karein (aur un par New Task Mail + WhatsApp bhejein)
        $recurringTaskService->processDueRecurrences($now);

        // 2. Reminders (ONLY Mail) & Due Date & Time alerts (Mail + WhatsApp)
        $tasks = Task::query()->whereNotNull('due_date')->get();

        foreach ($tasks as $task) {
            $dueDate = Carbon::parse($task->due_date);
            $users = $this->resolveUsers($task);

            if (empty($users)) {
                continue;
            }

            // Reminder Before Due Date -> ONLY Mail (agar reminder_time aur reminder_unit set hain)
            if (!empty($task->reminder_time) && (int) $task->reminder_time > 0 && !empty($task->reminder_unit)) {
                $reminderAt = $this->calculateReminderTime($dueDate, (int) $task->reminder_time, (string) $task->reminder_unit);

                if ($reminderAt && $now->gte($reminderAt) && $now->lt($dueDate)) {
                    $reminderCacheKey = "task_reminder_sent_{$task->id}_" . $dueDate->format('YmdHi');
                    if (Cache::add($reminderCacheKey, true, now()->addDays(7))) {
                        $notificationService->notifyTaskReminder($task, $users);
                    }
                }
            }

            // Due Date & Time -> Mail + WhatsApp
            if ($now->gte($dueDate)) {
                $dueCacheKey = "task_due_sent_{$task->id}_" . $dueDate->format('YmdHi');
                if (Cache::add($dueCacheKey, true, now()->addDays(7))) {
                    $notificationService->notifyTaskDueDate($task, $users);
                }
            }
        }

        return self::SUCCESS;
    }

    protected function calculateReminderTime(Carbon $dueDate, int $time, string $unit): ?Carbon
    {
        return match (strtolower($unit)) {
            'minutes' => $dueDate->copy()->subMinutes($time),
            'hours'   => $dueDate->copy()->subHours($time),
            'days'    => $dueDate->copy()->subDays($time),
            default   => null,
        };
    }

    protected function resolveUsers(Task $task): array
    {
        if (method_exists($task, 'users')) {
            $users = $task->users()->get()->all();
            if (!empty($users)) {
                return $users;
            }
        }

        if (!empty($task->user) && is_object($task->user)) {
            return [$task->user];
        }

        return [];
    }
}
