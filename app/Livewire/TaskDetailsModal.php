<?php

namespace App\Livewire;

use App\Jobs\SendReminderJob;
use App\Jobs\SendTaskAssignedWhatsAppJob;
use App\Jobs\SendTaskDueWhatsAppJob;
use App\Jobs\SendTaskUpdateJob;
use App\Mail\TaskAssignedMail;
use App\Models\Category;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\Notification;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;
use App\Support\TaskUrlCipher;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Task Details | TMS')]
class TaskDetailsModal extends Component
{
    public string $route = '';
    public bool $isReminderEnabled = false;
    public bool $isOpen = false;
    public bool $isSaving = false;
    public ?int $taskId = null;
    public ?string $title = null;
    public ?string $description = null;
    public ?int $category_id = null;
    public string $priority = 'low';
    public string $recurrence = 'none';
    public bool $enableRepeatTask = false;
    public ?string $due_date = null;
    public ?string $recurrence_end_date = null;
    public string $status = 'pending';

    /** @var array<int, string> */
    public array $selectedDays = [];
    public string $reminderTime = '';
    public string $reminderUnit = '';
    public string $reminderError = '';

    /** @var array<int, int> */
    public array $selectedUsers = [];

    /** @var EloquentCollection<int, Category>|null */
    public $categories;

    /** @var EloquentCollection<int, Group>|null */
    public $labels;
    public string $remark = '';
    public bool $isEditMode = false;
    public ?int $label_id = null;

    /** @var mixed */
    public $label;

    /** @var array<int, array<int, int>> */
    public array $groupUserMap = [];

    /** @var EloquentCollection<int, User>|null */
    public $users;

    /**
     * Task Reminder Before Due Date: Strictly Mail Only (No WhatsApp)
     * @var array<int, string>
     */
    private array $reminderChannel = ['email'];

    /**
     * Task Due Date & Time: Mail + WhatsApp
     * @var array<int, string>
     */
    public array $dueDateChannel = ['email', 'SMS'];

    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'description' => 'required|string|max:1000',
            'category_id' => 'required|exists:categories,id',
            'priority' => 'required|in:low,medium,high',
            'label_id' => 'nullable|exists:groups,id',
            'recurrence' => 'required|in:none,daily,weekly,monthly',
            'due_date' => 'nullable|date_format:d/m/Y H:i',
            'recurrence_end_date' => 'nullable|date_format:d/m/Y',
            'status' => 'required|in:pending,in_progress,completed',
            'selectedUsers' => 'required|array|min:1',
            'selectedUsers.*' => 'exists:users,id',
            'reminderTime' => 'nullable|required_with:reminderUnit|integer|min:1',
            'reminderUnit' => 'nullable|required_with:reminderTime|in:minutes,hours,days',
        ];
    }

    /** @var array<string, string> */
    protected $listeners = [
        'openTaskModal' => 'open',
        'closeTaskModal' => 'close',
        'openTaskDetailsModal' => 'edit',
    ];

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Please enter task title.',
            'description.required' => 'Please enter task description.',
            'category_id.required' => 'Please select category.',
            'priority.required' => 'Please select priority.',
            'recurrence.required' => 'Please select recurrence.',
            'due_date.date_format' => 'Due date must be in format: dd/mm/yyyy hh:mm.',
            'status.required' => 'Task status is required.',
            'selectedUsers.required' => 'Please select at least one user.',
            'selectedUsers.min' => 'Please select at least one user.',
            'reminderTime.required_with' => 'Please enter reminder time.',
            'reminderUnit.required_with' => 'Please select reminder unit.',
        ];
    }

    public function open(): void
    {
        $this->loadDropdownData();
        $this->resetForm();
        $this->isOpen = true;
        $this->dispatch('addtaskmodalopened');
    }

    public function close(): void
    {
        $this->resetForm();
        $this->isOpen = false;
    }

    public function getRandomColor(): string
    {
        return sprintf('#%06X', mt_rand(0, 0xffffff));
    }

    public function mount(int|string|null $cipher = null, ?int $taskId = null): void
    {
        $this->route = Route::currentRouteName() ?? '';
        $this->loadDropdownData();

        $resolvedId = $this->resolveTaskIdFromCipherOrId($cipher ?? $taskId);

        if ($resolvedId) {
            $this->edit($resolvedId);
        }
    }

    private function resolveTaskIdFromCipherOrId(int|string|null $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        $decoded = TaskUrlCipher::decode($value, context: 'task_detail');
        $rawId = $decoded['task_id'] ?? $decoded['id'] ?? null;

        if ($rawId !== null && is_scalar($rawId) && ctype_digit((string) $rawId)) {
            return (int) $rawId;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }

    private function loadDropdownData(): void
    {
        $this->categories = Category::all();
        $this->labels = Group::all();
        $this->label = Group::query()->select('id', 'label')->get();

        $users = User::query()
            ->where('status', 1)
            ->whereIn('role', ['super-admin', 'admin', 'hr', 'employee', 'manager'])
            ->get();

        $this->users = new EloquentCollection(
            $users->map(function ($user) {
                $user->randomcolor = $this->getRandomColor();
                return $user;
            })->all()
        );

        $this->groupUserMap = GroupUser::all()
            ->groupBy('group_id')
            ->map(fn($items) => $items->pluck('user_id')->map(fn($id) => (int) $id)->values()->all())
            ->toArray();
    }

    public function saveTask(): void
    {
        if ($this->isSaving) {
            return;
        }

        $this->isSaving = true;

        if (!$this->enableRepeatTask) {
            $this->recurrence = 'none';
            $this->selectedDays = [];
            $this->recurrence_end_date = null;
        }

        $parsedDueDate = filled($this->due_date) ? Carbon::createFromFormat('d/m/Y H:i', $this->due_date) : null;
        $dueDate = ($parsedDueDate instanceof Carbon) ? $parsedDueDate->format('Y-m-d H:i:00') : null;

        $parsedRecurrenceEnd = filled($this->recurrence_end_date) ? Carbon::createFromFormat('d/m/Y', $this->recurrence_end_date) : null;
        $recurrenceEndDate = ($parsedRecurrenceEnd instanceof Carbon) ? $parsedRecurrenceEnd->format('Y-m-d') : null;

        $this->selectedUsers = array_values(array_unique(array_filter(array_map('intval', $this->selectedUsers))));

        $cacheKey = 'task-save-lock:' . Auth::id() . ':' . md5(
            (string) $this->title . '|' . (string) $this->description . '|' . (string) $this->category_id . '|' . (string) $dueDate
        );

        $lockAcquired = false;

        try {
            $this->validate();

            if (! Cache::add($cacheKey, true, now()->addSeconds(10))) {
                return;
            }
            $lockAcquired = true;

            DB::beginTransaction();

            $task = Task::create([
                'title' => $this->title,
                'description' => $this->description,
                'category_id' => $this->category_id,
                'priority' => $this->priority,
                'label_id' => filled($this->label_id) ? (int) $this->label_id : null,
                'recurrence' => $this->recurrence,
                'due_date' => $dueDate,
                'recurrence_end_date' => $recurrenceEndDate,
                'status' => $this->status,
                'user_id' => Auth::id(),
            ]);

            $task->parent_task_id = $task->id;
            $task->save();

            $this->handleTaskRecurrence($task);
            $this->handleTaskAssignments($task, true);
            $this->createInstantNotifications($task);
            $this->scheduleTaskMailFlow($task, $this->selectedUsers);

            DB::commit();

            $this->dispatch('taskCreated');
            $this->close();

            $this->dispatch('notify', [
                'message' => 'Task created successfully.',
                'type' => 'success',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($lockAcquired) {
                Cache::forget($cacheKey);
            }
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($lockAcquired) {
                Cache::forget($cacheKey);
            }

            Log::error('Task Save Error: ' . $e->getMessage());

            $this->dispatch('notify', [
                'message' => 'Task Save Error: ' . $e->getMessage(),
                'type' => 'error',
            ]);
        } finally {
            $this->isSaving = false;
        }
    }

    private function handleTaskRecurrence(Task $task): void
    {
        DB::table('task_recurrence_days')
            ->where('task_id', $task->id)
            ->delete();

        if ($this->recurrence !== 'none' && ! empty($this->selectedDays)) {
            foreach ($this->selectedDays as $day) {
                DB::table('task_recurrence_days')->insert([
                    'task_id' => $task->id,
                    'day' => $day,
                ]);
            }
        }
    }

    private function handleTaskAssignments(Task $task, bool $sendInitialAssignmentAlerts = true): void
    {
        $selectedUsers = array_values(array_unique(array_filter(array_map('intval', $this->selectedUsers))));

        DB::table('task_assignments')
            ->where('task_id', $task->id)
            ->delete();

        foreach ($selectedUsers as $userId) {
            DB::table('task_assignments')->updateOrInsert(
                [
                    'task_id' => $task->id,
                    'user_id' => $userId,
                ],
                [
                    'assigned_at' => now(),
                ]
            );
        }

        if (! $sendInitialAssignmentAlerts || empty($selectedUsers)) {
            return;
        }

        DB::afterCommit(function () use ($task, $selectedUsers): void {
            $users = User::query()->whereIn('id', $selectedUsers)->get();

            foreach ($users as $user) {
                if (filled($user->email)) {
                    $mailCacheKey = 'task_assigned_mail_sent_' . $task->id . '_' . $user->id;

                    if (Cache::add($mailCacheKey, true, now()->addDays(7))) {
                        try {
                            Mail::to($user->email)->send(new TaskAssignedMail($task, $user));
                        } catch (\Throwable $e) {
                            Cache::forget($mailCacheKey);
                            Log::error('TaskAssignedMail dispatch failed: ' . $e->getMessage(), [
                                'task_id' => $task->id,
                                'user_id' => $user->id,
                            ]);
                        }
                    }
                }

                $phoneNumber = $user->phone_number ?? $user->mobile_number ?? null;

                if (filled($phoneNumber)) {
                    $whatsappCacheKey = 'task_assigned_whatsapp_dispatch_' . $task->id . '_' . $user->id;

                    if (Cache::add($whatsappCacheKey, true, now()->addDays(7))) {
                        try {
                            SendTaskAssignedWhatsAppJob::dispatch($task->id, $user->id);
                        } catch (\Throwable $e) {
                            Cache::forget($whatsappCacheKey);
                            Log::error('SendTaskAssignedWhatsAppJob dispatch failed: ' . $e->getMessage(), [
                                'task_id' => $task->id,
                                'user_id' => $user->id,
                            ]);
                        }
                    }
                }
            }
        });
    }

    private function fillReminderFields(Task $task): void
    {
        /** @var Reminder|null $reminder */
        $reminder = Reminder::query()
            ->where('task_id', $task->id)
            ->where('reminder_value', '>', 0)
            ->whereIn('reminder_unit', ['minutes', 'hours', 'days'])
            ->orderByDesc('id')
            ->first();

        if (! $reminder) {
            $this->isReminderEnabled = false;
            $this->reminderTime = '';
            $this->reminderUnit = '';
            return;
        }

        $this->isReminderEnabled = true;
        $this->reminderTime = (string) ((int) $reminder->reminder_value);
        $this->reminderUnit = trim((string) $reminder->reminder_unit);
    }

    /**
     * @param int|string|Task $taskId
     */
    public function edit($taskId): void
    {
        $this->resetValidation();
        $this->reminderError = '';

        $id = $taskId instanceof Task
            ? $taskId->id
            : ($this->resolveTaskIdFromCipherOrId($taskId) ?? (int) $taskId);
        $task = Task::findOrFail($id);

        $this->taskId = $task->id;
        $this->title = $task->title;
        $this->description = $task->description;
        $this->category_id = $task->category_id;
        $this->label_id = $task->label_id;
        $this->priority = $task->priority ?? 'low';
        $this->enableRepeatTask = $task->recurrence !== 'none';
        $this->recurrence = $task->recurrence ?? 'none';
        $this->due_date = $task->due_date
            ? Carbon::parse((string) $task->due_date)->format('d/m/Y H:i')
            : null;
        $this->recurrence_end_date = $task->recurrence_end_date
            ? Carbon::parse((string) $task->recurrence_end_date)->format('d/m/Y')
            : null;
        $this->status = $task->status;
        $this->isEditMode = true;

        $this->fillReminderFields($task);
        $this->selectedUsers = DB::table('task_assignments')
            ->where('task_id', $this->taskId)
            ->pluck('user_id')
            ->map(fn($uid) => (int) $uid)
            ->values()
            ->all();
        $this->selectedDays = DB::table('task_recurrence_days')
            ->where('task_id', $this->taskId)
            ->pluck('day')
            ->toArray();
        $this->isOpen = true;
    }

    public function updateTask(): void
    {
        if (empty($this->selectedUsers) && $this->taskId) {
            $this->selectedUsers = DB::table('task_assignments')
                ->where('task_id', $this->taskId)
                ->pluck('user_id')
                ->map(fn($uid) => (int) $uid)
                ->values()
                ->all();
        }

        if (! $this->enableRepeatTask) {
            $this->recurrence = 'none';
            $this->selectedDays = [];
            $this->recurrence_end_date = null;
        }

        $this->validate();

        $parsedDueDate = filled($this->due_date) ? Carbon::createFromFormat('d/m/Y H:i', $this->due_date) : null;
        $dueDate = ($parsedDueDate instanceof Carbon) ? $parsedDueDate->format('Y-m-d H:i:00') : null;

        $parsedRecurrenceEnd = filled($this->recurrence_end_date) ? Carbon::createFromFormat('d/m/Y', $this->recurrence_end_date) : null;
        $recurrenceEndDate = ($parsedRecurrenceEnd instanceof Carbon) ? $parsedRecurrenceEnd->format('Y-m-d') : null;

        DB::beginTransaction();

        try {
            $task = Task::findOrFail($this->taskId);

            $previousDueDate = $task->due_date ? Carbon::parse((string) $task->due_date)->format('Y-m-d H:i:00') : null;
            $previousReminder = Reminder::query()
                ->where('task_id', $task->id)
                ->where('reminder_value', '>', 0)
                ->whereIn('reminder_unit', ['minutes', 'hours', 'days'])
                ->orderByDesc('id')
                ->first();

            $previousReminderTime = $previousReminder ? (string) ((int) $previousReminder->reminder_value) : '';
            $previousReminderUnit = $previousReminder ? trim((string) $previousReminder->reminder_unit) : '';

            $task->update([
                'title' => $this->title,
                'description' => $this->description,
                'category_id' => $this->category_id,
                'priority' => $this->priority,
                'label_id' => filled($this->label_id) ? (int) $this->label_id : null,
                'recurrence' => $this->recurrence,
                'due_date' => $dueDate,
                'recurrence_end_date' => $recurrenceEndDate,
                'status' => $this->status,
            ]);

            $this->handleTaskAssignments($task, false);
            $this->handleTaskRecurrence($task);
            $this->createInstantNotifications($task);
            $this->scheduleTaskMailFlow($task, $this->selectedUsers);

            DB::commit();

            $task->refresh();

            $updateMessage = $this->buildTaskUpdateMessage(
                $task,
                $previousDueDate,
                $dueDate,
                $previousReminderTime,
                $previousReminderUnit
            );

            foreach ($task->assignedUsers as $user) {
                SendTaskUpdateJob::dispatch(
                    $task,
                    $user,
                    $updateMessage
                );
            }

            $this->dispatch('taskUpdated');
            $this->close();

            $this->dispatch('notify', [
                'message' => 'Task updated successfully.',
                'type' => 'success',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Task Update Error: ' . $e->getMessage());

            $this->dispatch('notify', [
                'message' => 'Update Error: ' . $e->getMessage(),
                'type' => 'error',
            ]);
        }
    }

    private function buildTaskUpdateMessage(
        Task $task,
        ?string $previousDueDate,
        ?string $newDueDate,
        string $previousReminderTime,
        string $previousReminderUnit
    ): string {
        $parts = ["Task '{$task->title}' details updated successfully."];

        if ($previousDueDate !== $newDueDate) {
            $formattedDue = filled($newDueDate)
                ? Carbon::parse((string) $newDueDate)->format('d/m/Y h:i A')
                : 'Not Set';
            $parts[] = "Updated Due Date & Time: {$formattedDue}.";
        }

        $currentReminderTime = filled($this->reminderTime) ? (string) ((int) $this->reminderTime) : '';
        $currentReminderUnit = filled($this->reminderUnit) ? trim((string) $this->reminderUnit) : '';

        if ($previousReminderTime !== $currentReminderTime || $previousReminderUnit !== $currentReminderUnit) {
            if ($currentReminderTime !== '' && $currentReminderUnit !== '') {
                $unitLabel = $this->formatReminderWindow((int) $currentReminderTime, $currentReminderUnit);
                $parts[] = "Updated Reminder: {$unitLabel} before due date (Email only).";
            } else {
                $parts[] = "Reminder before due date removed.";
            }
        }

        return implode(' ', $parts);
    }

    private function formatReminderWindow(int $value, string $unit): string
    {
        $unitLower = strtolower($unit);
        $singular = match ($unitLower) {
            'minutes' => 'minute',
            'hours' => 'hour',
            'days' => 'day',
            default => $unitLower,
        };

        return $value === 1 ? "1 {$singular}" : "{$value} {$unitLower}";
    }

    private function buildReminderMessage(Task $task, int $value, string $unit): string
    {
        $windowLabel = $this->formatReminderWindow($value, $unit);
        $dueText = filled($task->due_date)
            ? Carbon::parse((string) $task->due_date)->format('d/m/Y h:i A')
            : 'soon';

        return match (strtolower($unit)) {
            'minutes' => "Reminder: Your task '{$task->title}' is going to finish in {$windowLabel} (Due on {$dueText}). Please complete it before the due time.",
            'hours' => "Reminder: Your task '{$task->title}' is due in {$windowLabel} (Due on {$dueText}). Kindly finish it before the deadline.",
            'days' => "Reminder: Your task '{$task->title}' is due in {$windowLabel} (Due on {$dueText}). Please plan ahead so it finishes on time.",
            default => "Reminder: Your task '{$task->title}' is due in {$windowLabel} (Due on {$dueText}).",
        };
    }

    /**
     * Monthly anchor day clamping (min(anchorDay, daysInTargetMonth)) without adding DB columns.
     */
    public function resolveClampedMonthlyDate(Carbon $anchorDueDate, Carbon $targetMonthStart): Carbon
    {
        $anchorDay = $anchorDueDate->day;
        $daysInMonth = $targetMonthStart->copy()->daysInMonth;
        $clampedDay = min($anchorDay, $daysInMonth);

        return $targetMonthStart->copy()
            ->day($clampedDay)
            ->setTime($anchorDueDate->hour, $anchorDueDate->minute, $anchorDueDate->second);
    }

    public function resetForm(): void
    {
        $this->taskId = null;
        $this->title = '';
        $this->description = '';
        $this->category_id = null;
        $this->label_id = null;
        $this->priority = 'low';
        $this->recurrence = 'none';
        $this->due_date = null;
        $this->recurrence_end_date = null;
        $this->status = 'pending';
        $this->selectedUsers = [];
        $this->selectedDays = [];
        $this->reminderTime = '';
        $this->reminderUnit = '';
        $this->reminderError = '';
        $this->isEditMode = false;
        $this->isReminderEnabled = false;
        $this->enableRepeatTask = false;
    }

    public function render(): View
    {
        return view('livewire.task-details-modal');
    }

    public function createInstantNotifications(Task $task): void
    {
        $selectedUsers = array_values(array_unique(array_filter(array_map('intval', $this->selectedUsers))));
        foreach ($selectedUsers as $userId) {
            Notification::where('task_id', $task->id)
                ->where('user_id', $userId)
                ->delete();
            DB::table('notifications')->insert([
                'user_id' => $userId,
                'task_id' => $task->id,
                'type' => 'due_date',
                'message' => 'You have been assigned to task "' . $task->title . '".',
                'sent_at' => now(),
            ]);
        }
    }

    public function scheduleTaskMailFlow(Task $task, array $selectedUsers): void
    {
        $selectedUsers = array_values(array_unique(array_filter(array_map('intval', $selectedUsers))));

        Reminder::query()->where('task_id', $task->id)->delete();

        if ($task->status === 'completed' || empty($selectedUsers)) {
            return;
        }

        if (! empty($task->due_date)) {
            $dueDateTime = Carbon::parse($task->due_date);

            foreach ($selectedUsers as $userId) {
                $this->createAndDispatchDueDateReminder($task, $userId, $dueDateTime->copy());
            }
        }

        if (empty($this->reminderTime) || empty($this->reminderUnit)) {
            return;
        }

        $reminderValue = (int) $this->reminderTime;
        $reminderUnit = strtolower(trim((string) $this->reminderUnit));

        if ($reminderValue < 1 || ! in_array($reminderUnit, ['minutes', 'hours', 'days'], true)) {
            return;
        }

        if (empty($task->due_date)) {
            return;
        }

        $reminderMessage = $this->buildReminderMessage($task, $reminderValue, $reminderUnit);

        foreach ($selectedUsers as $userId) {
            $baseTime = Carbon::parse($task->due_date);

            $sendAt = match ($reminderUnit) {
                'minutes' => $baseTime->copy()->subMinutes($reminderValue),
                'hours' => $baseTime->copy()->subHours($reminderValue),
                'days' => $baseTime->copy()->subDays($reminderValue),
            };

            if ($sendAt->isFuture()) {
                $this->createAndDispatchReminder(
                    $task,
                    $userId,
                    $sendAt,
                    $reminderMessage,
                    $reminderUnit,
                    $reminderValue
                );
            }
        }
    }

    private function createAndDispatchDueDateReminder(Task $task, int $userId, Carbon $sendAt): void
    {
        if ($sendAt->isPast() || $task->status === 'completed') {
            return;
        }

        $reminder = Reminder::create([
            'task_id' => $task->id,
            'user_id' => $userId,
            'reminder_time' => $sendAt,
            'reminder_unit' => 'minutes',
            'reminder_value' => 0,
        ]);

        SendReminderJob::dispatch(
            $reminder->id,
            $this->dueDateChannel,
            "Task '{$task->title}' is due now."
        )->delay($sendAt)->afterCommit();

        SendTaskDueWhatsAppJob::dispatch($task->id, $userId, $sendAt->toDateTimeString())
            ->delay($sendAt)
            ->afterCommit();
    }

    private function createAndDispatchReminder(
        Task $task,
        int $userId,
        Carbon $sendAt,
        string $message,
        string $reminderUnit,
        int $reminderValue
    ): void {
        if ($sendAt->isPast() || $task->status === 'completed') {
            return;
        }

        $reminder = Reminder::create([
            'task_id' => $task->id,
            'user_id' => $userId,
            'reminder_time' => $sendAt,
            'reminder_unit' => $reminderUnit,
            'reminder_value' => $reminderValue,
        ]);

        SendReminderJob::dispatch(
            $reminder->id,
            $this->reminderChannel,
            $message
        )->delay($sendAt)->afterCommit();
    }
}
