<?php

namespace App\Services;

use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RecurringTaskService
{
    public function __construct(
        protected TaskNotificationService $notificationService
    ) {}

    /**
     * Existing columns ke basis par due recurring tasks se naye tasks generate karta hai.
     * Koi naya DB column add nahi kiya gaya hai.
     */
    public function processDueRecurrences(?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy();
        $createdTasks = [];

        $recurringTasks = Task::query()
            ->where(function ($q) {
                $q->where('enable_repeat_task', true)
                  ->orWhere('is_repeat', true)
                  ->orWhereIn('recurrence', ['daily', 'weekly', 'monthly']);
            })
            ->whereNotNull('due_date')
            ->whereIn('recurrence', ['daily', 'weekly', 'monthly'])
            ->get();

        foreach ($recurringTasks as $task) {
            $targetDueDate = $this->resolveNextDueDateForTask($task, $now);

            if (!$targetDueDate) {
                continue;
            }

            // Agar scheduler tabhi trigger ho jab current time target due date (ya uske aage) aa chuka ho
            if ($now->lt($targetDueDate)) {
                continue;
            }

            // Recurrence end date check (agar set hai aur target date usse aage hai toh skip)
            if (!empty($task->recurrence_end_date)) {
                $endDate = Carbon::parse($task->recurrence_end_date)->endOfDay();
                if ($targetDueDate->gt($endDate)) {
                    continue;
                }
            }

            // Duplicate check: usi title/category/due_date ke saath task pehle se na bana ho
            $alreadyExists = Task::query()
                ->where('title', $task->title)
                ->where('due_date', $targetDueDate->format('Y-m-d H:i:s'))
                ->exists();

            if ($alreadyExists) {
                continue;
            }

            $newTask = DB::transaction(function () use ($task, $targetDueDate) {
                $attributes = $task->getAttributes();
                unset(
                    $attributes[$task->getKeyName()],
                    $attributes['created_at'],
                    $attributes['updated_at']
                );

                // Naya generated task fresh status aur naye due_date ke saath banega
                $attributes['due_date'] = $targetDueDate->format('Y-m-d H:i:s');
                $attributes['status'] = 'pending';

                $childTask = Task::create($attributes);

                // Agar task aur users ke beech many-to-many relation 'users' exist karta hai toh sync karein
                if (method_exists($task, 'users')) {
                    $userIds = $task->users()->pluck('users.id')->all();
                    if (!empty($userIds)) {
                        $childTask->users()->sync($userIds);
                    }
                }

                return $childTask;
            });

            $createdTasks[] = $newTask;

            // Naya task generate hote hi Task Create flow -> Mail + WhatsApp
            $users = $this->resolveAssignedUsers($newTask);
            $this->notificationService->notifyTaskCreated($newTask, $users);
        }

        return $createdTasks;
    }

    /**
     * Daily, Weekly, aur Monthly ke liye next valid Due Date + original Time calculate karta hai.
     */
    public function resolveNextDueDateForTask(Task $task, Carbon $now): ?Carbon
    {
        $baseDue = Carbon::parse($task->due_date);
        $hour = $baseDue->hour;
        $minute = $baseDue->minute;
        $second = $baseDue->second;

        $recurrence = strtolower((string) $task->recurrence);

        if ($recurrence === 'daily') {
            $candidate = $now->copy()->setTime($hour, $minute, $second);
            if ($candidate->lte($baseDue)) {
                $candidate = $baseDue->copy()->addDay()->setTime($hour, $minute, $second);
            }
            return $candidate;
        }

        if ($recurrence === 'weekly') {
            $selectedDays = $this->normalizeSelectedDays($task->selected_days ?? null, $baseDue);
            if (empty($selectedDays)) {
                return null;
            }

            $dayMap = [
                'Su' => Carbon::SUNDAY,
                'Mo' => Carbon::MONDAY,
                'Tu' => Carbon::TUESDAY,
                'We' => Carbon::WEDNESDAY,
                'Th' => Carbon::THURSDAY,
                'Fr' => Carbon::FRIDAY,
                'Sa' => Carbon::SATURDAY,
            ];

            $targetWeekdays = array_values(array_filter(array_map(
                fn ($d) => $dayMap[$d] ?? null,
                $selectedDays
            )));

            if (empty($targetWeekdays)) {
                return null;
            }

            // Aaj se aage next matching weekday check karein (after baseDue date)
            $cursor = $now->copy()->startOfDay();
            if ($cursor->lte($baseDue->copy()->startOfDay())) {
                $cursor = $baseDue->copy()->addDay()->startOfDay();
            }

            for ($i = 0; $i <= 14; $i++) {
                $checkDate = $cursor->copy()->addDays($i);
                if (in_array($checkDate->dayOfWeek, $targetWeekdays, true)) {
                    $candidate = $checkDate->setTime($hour, $minute, $second);
                    if ($candidate->gt($baseDue)) {
                        return $candidate;
                    }
                }
            }

            return null;
        }

        if ($recurrence === 'monthly') {
            // Original due_date ka day (e.g. 28, 29, 30, 31) anchor day ke taur par liya jayega
            $anchorDay = $baseDue->day;

            // Current aur agle mahine mein anchor day clamping check
            $monthsToCheck = [
                $now->copy()->startOfMonth(),
                $now->copy()->addMonthNoOverflow()->startOfMonth(),
                $baseDue->copy()->addMonthNoOverflow()->startOfMonth(),
            ];

            foreach ($monthsToCheck as $monthStart) {
                $daysInMonth = $monthStart->daysInMonth;
                $clampedDay = min($anchorDay, $daysInMonth);

                $candidate = $monthStart->copy()
                    ->day($clampedDay)
                    ->setTime($hour, $minute, $second);

                if ($candidate->gt($baseDue) && $now->gte($candidate)) {
                    return $candidate;
                }
            }

            return null;
        }

        return null;
    }

    protected function normalizeSelectedDays($rawDays, Carbon $baseDue): array
    {
        if (is_string($rawDays)) {
            $decoded = json_decode($rawDays, true);
            if (is_array($decoded)) {
                $rawDays = $decoded;
            } else {
                $rawDays = array_filter(array_map('trim', explode(',', $rawDays)));
            }
        }

        if (is_array($rawDays) && !empty($rawDays)) {
            return array_values($rawDays);
        }

        // Fallback: agar selected_days empty hai toh baseDue ka weekday le lein
        $fallbackMap = [
            Carbon::SUNDAY => 'Su',
            Carbon::MONDAY => 'Mo',
            Carbon::TUESDAY => 'Tu',
            Carbon::WEDNESDAY => 'We',
            Carbon::THURSDAY => 'Th',
            Carbon::FRIDAY => 'Fr',
            Carbon::SATURDAY => 'Sa',
        ];

        return [$fallbackMap[$baseDue->dayOfWeek] ?? 'Mo'];
    }

    protected function resolveAssignedUsers(Task $task): iterable
    {
        if (method_exists($task, 'users')) {
            $users = $task->users()->get();
            if ($users->isNotEmpty()) {
                return $users;
            }
        }

        if (!empty($task->user) && is_object($task->user)) {
            return [$task->user];
        }

        return [];
    }
}
