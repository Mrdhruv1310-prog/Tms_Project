<?php

namespace App\Livewire;

use App\Jobs\SendReminderJob;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\TaskCompletionRequest;
use App\Models\TaskConversation;
use App\Models\User;
use App\Support\TaskUrlCipher;
use Carbon\Carbon;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Support\Enums\ActionSize;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class TaskTable extends Component implements HasForms, HasTable
{
    use InteractsWithTable;
    use InteractsWithForms;

    public string $taskView;
    protected string $layout = 'components.layouts.app';

    /** @var array<string, string> */
    protected $listeners = ['taskCreated' => '$refresh', 'taskStatusUpdated' => '$refresh'];

    public ?string $statusFilter = null;
    public ?string $categoryFilter = null;
    public ?int $userFilter = null;

    public ?string $filterDate = null;
    public ?string $filterTimeRange = null;
    public ?string $filterYear = null;
    public ?string $filterMonth = null;
    public ?string $groupFilter = null;
    public ?string $scopeFilter = null;
    public ?string $urlToken = null;

    /** @var array<string, mixed> */
    public array $extraFilters = [];

    /** @var array<int, array<int, object>> */
    private array $transferCache = [];

    /** @var array<int, string> */
    private array $userNameCache = [];

    public function mount(?string $token = null): void
    {
        $this->urlToken = $token;
        $decoded = TaskUrlCipher::decode($token, context: 'tasks');

        $allowedStatuses = ['pending', 'in_progress', 'completed', 'canceled'];

        $this->taskView = (string) ($decoded['task_view'] ?? request()->get('task_view', 'all_tasks'));
        $this->filterDate = $decoded['date'] ?? request()->get('date', session('dashboard_date'));
        $this->filterTimeRange = $decoded['time_range'] ?? request()->get('time_range', session('dashboard_time_range', 'all'));
        $this->filterYear = isset($decoded['year']) ? (string) $decoded['year'] : request()->get('year', session('dashboard_year'));
        $this->filterMonth = isset($decoded['month']) ? (string) $decoded['month'] : request()->get('month', session('dashboard_month'));
        $this->scopeFilter = isset($decoded['scope']) ? (string) $decoded['scope'] : null;

        if (request()->is('tasks/user*')) {
            if (!empty($decoded['user_id'])) {
                $this->userFilter = (int) $decoded['user_id'];
            } elseif (request()->has('user_id')) {
                $this->userFilter = (int) request()->get('user_id');
            } elseif ($this->scopeFilter === 'user') {
                $this->userFilter = (int) Auth::id();
            }

            $statusSegment = request()->segment(3);
            if ($statusSegment && in_array($statusSegment, $allowedStatuses, true)) {
                $this->statusFilter = $statusSegment;
            }
        } elseif (request()->is('tasks/category*')) {
            $categorySegment = request()->segment(3);
            $statusSegment = request()->segment(4);

            if ($categorySegment) {
                $this->categoryFilter = urldecode((string) $categorySegment);
            }
            if ($statusSegment && in_array($statusSegment, $allowedStatuses, true)) {
                $this->statusFilter = $statusSegment;
            }
        } else {
            if (!empty($decoded['user_id'])) {
                $this->userFilter = (int) $decoded['user_id'];
            }

            $statusSegment = request()->segment(2);
            if ($statusSegment && in_array($statusSegment, $allowedStatuses, true)) {
                $this->statusFilter = $statusSegment;
            }
        }

        if (!empty($decoded['status']) && in_array((string) $decoded['status'], $allowedStatuses, true)) {
            $this->statusFilter = (string) $decoded['status'];
        } elseif (!$this->statusFilter && request()->has('status')) {
            $reqStatus = (string) request()->get('status');
            if (in_array($reqStatus, $allowedStatuses, true)) {
                $this->statusFilter = $reqStatus;
            }
        }

        if (!empty($decoded['category'])) {
            $this->categoryFilter = urldecode((string) $decoded['category']);
        } elseif (!$this->categoryFilter && request()->has('category')) {
            $this->categoryFilter = urldecode((string) $decoded['category']);
        }

        if (!empty($decoded['group'])) {
            $this->groupFilter = urldecode((string) $decoded['group']);
        } elseif (!$this->groupFilter && request()->has('group')) {
            $this->groupFilter = urldecode((string) $decoded['group']);
        }

        $this->extraFilters = array_diff_key($decoded, array_flip([
            'task_view',
            'status',
            'category',
            'user_id',
            'group',
            'scope',
            'date',
            'time_range',
            'year',
            'month',
        ]));
    }

    /**
     * @return array<int, object>
     */
    private function getTransfersForTask(int $taskId): array
    {
        if (array_key_exists($taskId, $this->transferCache)) {
            return $this->transferCache[$taskId];
        }

        try {
            $rows = DB::table('task_transfers')
                ->where('task_id', $taskId)
                ->orderBy('id')
                ->get()
                ->all();
        } catch (\Throwable $e) {
            $rows = [];
        }

        return $this->transferCache[$taskId] = $rows;
    }

    private function getLatestTransfer(Task $task): ?object
    {
        $rows = $this->getTransfersForTask((int) $task->id);
        return $rows !== [] ? $rows[count($rows) - 1] : null;
    }

    private function getTransferApprovalState(?object $transfer): string
    {
        if (!$transfer) {
            return 'none';
        }

        if (property_exists($transfer, 'approval_status') && filled($transfer->approval_status)) {
            return strtolower((string) $transfer->approval_status);
        }

        if (property_exists($transfer, 'status') && filled($transfer->status)) {
            return strtolower((string) $transfer->status);
        }

        $remark = (string) ($transfer->remark ?? '');
        if (str_starts_with($remark, '[PENDING_TRANSFER]')) {
            return 'pending';
        }
        if (str_starts_with($remark, '[REJECTED_TRANSFER]')) {
            return 'rejected';
        }
        if (str_starts_with($remark, '[APPROVED_TRANSFER]')) {
            return 'approved';
        }

        return 'approved';
    }

    private function hasPendingTransferRequest(Task $task): bool
    {
        return $this->getTransferApprovalState($this->getLatestTransfer($task)) === 'pending';
    }

    /**
     * @return array<int, int>
     */
    private function getTaskGroupMemberIds(Task $task): array
    {
        if (blank($task->label_id)) {
            return [];
        }

        try {
            $group = DB::table('groups')
                ->where('id', $task->label_id)
                ->orWhere('label', (string) $task->label_id)
                ->first();

            if (!$group) {
                return [];
            }

            foreach (['group_users', 'group_user', 'groups_users', 'user_groups'] as $pivot) {
                if (DB::getSchemaBuilder()->hasTable($pivot)) {
                    return DB::table($pivot)
                        ->where('group_id', $group->id)
                        ->pluck('user_id')
                        ->map(fn($id) => (int) $id)
                        ->unique()
                        ->values()
                        ->all();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Task group member lookup failed: ' . $e->getMessage());
        }

        return [];
    }

    /**
     * @return array<int, int>
     */
    private function getTaskAssigneeIds(Task $task): array
    {
        if ($task->relationLoaded('assignedUsers')) {
            return $task->assignedUsers->pluck('id')->map(fn($id) => (int) $id)->unique()->values()->all();
        }

        return DB::table('task_assignments')
            ->where('task_id', $task->id)
            ->pluck('user_id')
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function isSelfAssignedToAuthUser(Task $task): bool
    {
        $authId = (int) Auth::id();
        $creatorId = (int) ($task->creator?->id ?? $task->user_id);
        $assigneeIds = $this->getTaskAssigneeIds($task);

        if ($creatorId !== $authId) {
            return false;
        }

        return $assigneeIds === [] || (count($assigneeIds) === 1 && (int) $assigneeIds[0] === $authId);
    }

    private function resolveReviewActionState(Task $task): string
    {
        if ($this->isSelfAssignedToAuthUser($task)) {
            return 'assigned_me';
        }

        if ($this->hasPendingTransferRequest($task)) {
            return 'request_for_review';
        }

        $existing = $this->getLatestVerification($task);
        if ($existing && ($existing->approval_status ?? null) === 'pending') {
            return 'request_for_review';
        }

        return 'review_task';
    }

    /**
     * @return array<int, int>
     */
    private function getPendingVerificationTaskIds(): array
    {
        $latestIds = DB::table('task_verifications')
            ->selectRaw('MAX(id) as max_id')
            ->groupBy('task_id')
            ->pluck('max_id')
            ->filter()
            ->values()
            ->all();

        $verificationIds = $latestIds === []
            ? []
            : DB::table('task_verifications')
            ->whereIn('id', $latestIds)
            ->where('approval_status', 'pending')
            ->pluck('task_id')
            ->map(fn($id) => (int) $id)
            ->all();

        $transferIds = [];
        try {
            if (DB::getSchemaBuilder()->hasTable('task_transfers')) {
                $latestTransferRows = DB::table('task_transfers')
                    ->whereIn('id', fn($sub) => $sub->selectRaw('MAX(id)')->from('task_transfers')->groupBy('task_id'))
                    ->get();

                foreach ($latestTransferRows as $row) {
                    if ($this->getTransferApprovalState($row) === 'pending') {
                        $transferIds[] = (int) $row->task_id;
                    }
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return array_values(array_unique(array_merge($verificationIds, $transferIds)));
    }

    private function applyReviewActionFilter(Builder $query, ?string $value): void
    {
        if (blank($value) || !in_array($value, ['assigned_me', 'review_task', 'request_for_review'], true)) {
            return;
        }

        $authId = (int) Auth::id();
        $pendingTaskIds = $this->getPendingVerificationTaskIds();

        if ($value === 'request_for_review') {
            $pendingTaskIds === [] ? $query->whereRaw('1 = 0') : $query->whereIn('tasks.id', $pendingTaskIds);
            return;
        }

        if ($value === 'assigned_me') {
            $query->where('tasks.user_id', $authId)
                ->when($pendingTaskIds !== [], fn(Builder $q) => $q->whereNotIn('tasks.id', $pendingTaskIds))
                ->where(function (Builder $q) use ($authId) {
                    $q->whereDoesntHave('taskAssignments')
                        ->orWhere(function (Builder $sub) use ($authId) {
                            $sub->whereHas('taskAssignments', fn(Builder $aq) => $aq->where('user_id', $authId))
                                ->whereDoesntHave('taskAssignments', fn(Builder $aq) => $aq->where('user_id', '!=', $authId));
                        });
                });
            return;
        }

        if ($pendingTaskIds !== []) {
            $query->whereNotIn('tasks.id', $pendingTaskIds);
        }

        $query->where(function (Builder $q) use ($authId) {
            $q->where('tasks.user_id', '!=', $authId)
                ->orWhereHas('taskAssignments', fn(Builder $aq) => $aq->where('user_id', '!=', $authId));
        });
    }

    private function formatUserName(?User $user): string
    {
        if (!$user) {
            return 'Unknown User';
        }

        $name = trim((string) ($user->first_name ?? ''));
        return $name !== '' ? $name : ($user->name ?? ('User #' . $user->id));
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, string>
     */
    private function getUserNameMap(array $userIds): array
    {
        $missing = [];
        foreach ($userIds as $id) {
            $id = (int) $id;
            if ($id > 0 && !isset($this->userNameCache[$id])) {
                $missing[] = $id;
            }
        }

        if ($missing !== []) {
            $rows = DB::table('users')
                ->whereIn('id', array_unique($missing))
                ->select(['id', 'first_name', 'name'])
                ->get();

            foreach ($rows as $row) {
                $name = trim((string) ($row->first_name ?? ''));
                if ($name === '') {
                    $name = trim((string) ($row->name ?? ''));
                }
                $this->userNameCache[(int) $row->id] = $name !== '' ? $name : ('User #' . $row->id);
            }
        }

        $result = [];
        foreach ($userIds as $id) {
            $id = (int) $id;
            if (isset($this->userNameCache[$id])) {
                $result[$id] = $this->userNameCache[$id];
            }
        }

        return $result;
    }

    private function getTaskTransferDisplay(Task $task): string
    {
        $transfers = $this->getTransfersForTask((int) $task->id);
        if ($transfers === []) {
            return '-';
        }

        $userIds = [];
        foreach ($transfers as $t) {
            if (!empty($t->from_user_id)) {
                $userIds[] = (int) $t->from_user_id;
            }
            if (!empty($t->to_user_id)) {
                $userIds[] = (int) $t->to_user_id;
            }
        }
        $userMap = $this->getUserNameMap($userIds);

        $entries = [];
        foreach ($transfers as $transfer) {
            $state = $this->getTransferApprovalState($transfer);
            if ($state === 'rejected') {
                continue;
            }

            $fromName = (!empty($transfer->from_user_id) && isset($userMap[(int) $transfer->from_user_id]))
                ? $userMap[(int) $transfer->from_user_id]
                : 'Assignee';

            $toName = (!empty($transfer->to_user_id) && isset($userMap[(int) $transfer->to_user_id]))
                ? $userMap[(int) $transfer->to_user_id]
                : null;

            $notes = (string) ($transfer->transfer_notes ?? '');
            $reason = preg_match('/Reason:\s*(.+)$/i', $notes, $rMatch) ? trim($rMatch[1]) : '';
            if ($toName === null && preg_match('/\bto\s+(.+?)(?:\.\s*Reason:|$)/i', $notes, $tMatch)) {
                $toName = trim($tMatch[1]);
            }

            if ($toName !== null) {
                $label = $fromName . ' → ' . $toName;
                if ($state === 'pending') {
                    $label .= ' (Pending)';
                }
                if ($reason !== '') {
                    $label .= ' — ' . $reason;
                }
                $entries[] = $label;
            }
        }

        return $entries !== [] ? implode(' | ', $entries) : '-';
    }

    private function notifyNewTaskCreated(Task $newTask, User $creator, User $assignee, string $transferNote): void
    {
        $subject = 'New Task Assigned: ' . $newTask->title;
        $dueText = $newTask->due_date ? Carbon::parse($newTask->due_date)->format('d-m-Y H:i') : 'Not set';
        $bodyText = "Hello {$this->formatUserName($assignee)},\n\n"
            . "A new task has been assigned to you.\n"
            . "Task: {$newTask->title}\n"
            . "Assigned By: {$this->formatUserName($creator)}\n"
            . "Due Date: {$dueText}\n"
            . "Details: {$transferNote}\n";

        DB::afterCommit(function () use ($newTask, $assignee, $subject, $bodyText) {
            try {
                if (!empty($assignee->email)) {
                    Mail::raw($bodyText, fn($message) => $message->to($assignee->email)->subject($subject));
                }
            } catch (\Throwable $e) {
                Log::warning('New task email notification failed: ' . $e->getMessage());
            }

            try {
                $baseUrl = rtrim((string) (config('services.evolution.url') ?: env('EVOLUTION_API_URL', '')), '/');
                $instance = (string) (config('services.evolution.instance') ?: env('EVOLUTION_INSTANCE', ''));
                $apiKey = (string) (config('services.evolution.key') ?: env('EVOLUTION_API_KEY', ''));
                $phone = preg_replace('/\D+/', '', (string) ($assignee->phone ?? $assignee->mobile ?? ''));

                if ($baseUrl !== '' && $instance !== '' && $apiKey !== '' && $phone !== '') {
                    $phone = strlen($phone) === 10 ? '91' . $phone : $phone;
                    Http::timeout(10)
                        ->withHeaders(['apikey' => $apiKey])
                        ->post("{$baseUrl}/message/sendText/{$instance}", [
                            'number' => $phone,
                            'text' => $bodyText,
                        ]);
                }
            } catch (\Throwable $e) {
                Log::warning('New task WhatsApp notification failed: ' . $e->getMessage());
            }

            try {
                if (!empty($newTask->due_date) && class_exists(Reminder::class) && class_exists(SendReminderJob::class)) {
                    $remindAt = Carbon::parse($newTask->due_date)->subHour();
                    $reminder = Reminder::create([
                        'task_id' => $newTask->id,
                        'user_id' => $assignee->id,
                        'remind_at' => $remindAt->isFuture() ? $remindAt : now()->addMinutes(5),
                        'status' => 'pending',
                    ]);
                    SendReminderJob::dispatch($reminder->id)->delay($remindAt->isFuture() ? $remindAt : now()->addMinutes(5));
                }
            } catch (\Throwable $e) {
                Log::warning('New task reminder dispatch failed: ' . $e->getMessage());
            }
        });
    }

    private function getLatestVerification(Task $task): ?object
    {
        return DB::table('task_verifications')
            ->where('task_id', $task->id)
            ->latest('id')
            ->first();
    }

    private function applyDateFiltersToTaskQuery(Builder $query): void
    {
        if (filled($this->filterDate)) {
            $query->whereDate('created_at', Carbon::parse($this->filterDate)->format('Y-m-d'));
            return;
        }

        if ($this->filterTimeRange === 'today') {
            $query->whereDate('created_at', Carbon::today());
            return;
        } elseif ($this->filterTimeRange === 'this_week') {
            $query->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
            return;
        } elseif ($this->filterTimeRange === 'this_month') {
            $query->whereYear('created_at', Carbon::now()->year)->whereMonth('created_at', Carbon::now()->month);
            return;
        } elseif ($this->filterTimeRange === 'this_year') {
            $query->whereYear('created_at', Carbon::now()->year);
            return;
        }

        if (filled($this->filterYear)) {
            $query->whereYear('created_at', $this->filterYear);
        }
        if (filled($this->filterMonth)) {
            $query->whereMonth('created_at', $this->filterMonth);
        }
    }

    private function getTaskQuery(): Builder
    {
        /** @var User $user */
        $user = Auth::user();
        $authId = (int) $user->id;
        $userRole = strtolower($user->role ?? 'employee');

        $query = Task::query()->with(['creator', 'category', 'assignedUsers'])->whereHas('creator');
        $this->applyDateFiltersToTaskQuery($query);

        $userGroupIds = [];
        $userGroupLabels = [];

        try {
            foreach (['group_user', 'group_users', 'groups_users', 'user_groups'] as $pivot) {
                if (DB::getSchemaBuilder()->hasTable($pivot)) {
                    $userGroupIds = DB::table($pivot)->where('user_id', $authId)->pluck('group_id')->filter()->toArray();
                    break;
                }
            }
            if ($userGroupIds !== []) {
                $userGroupLabels = DB::table('groups')->whereIn('id', $userGroupIds)->pluck('label')->filter()->toArray();
            }
        } catch (\Throwable $e) {
            Log::warning('Group user pivot table check warning: ' . $e->getMessage());
        }

        if ($this->taskView === 'my_tasks') {
            $query->where(function (Builder $q) use ($authId, $userGroupIds, $userGroupLabels) {
                $q->whereHas('taskAssignments', fn(Builder $aq) => $aq->where('user_id', $authId));
                if ($userGroupIds !== [] || $userGroupLabels !== []) {
                    $q->orWhereIn('tasks.label_id', array_merge($userGroupIds, $userGroupLabels));
                }
            });
        } elseif ($this->taskView === 'assigned_to_others') {
            $query->where('tasks.user_id', $authId);
        } elseif (!in_array($userRole, ['super-admin', 'admin', 'manager'], true)) {
            $query->where(function (Builder $q) use ($authId, $userGroupIds, $userGroupLabels) {
                $q->where('tasks.user_id', $authId)
                    ->orWhereHas('taskAssignments', fn(Builder $aq) => $aq->where('user_id', $authId));
                if ($userGroupIds !== [] || $userGroupLabels !== []) {
                    $q->orWhereIn('tasks.label_id', array_merge($userGroupIds, $userGroupLabels));
                }
            });
        }

        if (!empty($this->userFilter)) {
            $targetUserId = $this->userFilter;
            $query->where(function (Builder $q) use ($targetUserId) {
                $q->where('tasks.user_id', $targetUserId)
                    ->orWhereHas('taskAssignments', fn(Builder $subQ) => $subQ->where('user_id', $targetUserId));
            });
        }

        if (!empty($this->categoryFilter)) {
            $query->whereHas('category', fn(Builder $catQuery) => $catQuery->where('name', $this->categoryFilter));
        }

        if (!empty($this->statusFilter) && in_array($this->statusFilter, ['pending', 'in_progress', 'completed', 'canceled'], true)) {
            $query->where('tasks.status', $this->statusFilter);
        }

        if (!empty($this->groupFilter)) {
            $groupName = trim($this->groupFilter);
            $group = DB::table('groups')->where('label', $groupName)->orWhere('id', $groupName)->first();
            if ($group) {
                $query->where(function (Builder $q) use ($group, $groupName) {
                    $q->where('tasks.label_id', (string) $group->id)
                        ->orWhere('tasks.label_id', $group->id)
                        ->orWhere('tasks.label_id', $groupName);
                });
            } else {
                $query->where('tasks.label_id', $groupName);
            }
        }

        if (!empty($this->extraFilters['priority']) && in_array((string) $this->extraFilters['priority'], ['low', 'medium', 'high'], true)) {
            $query->where('tasks.priority', (string) $this->extraFilters['priority']);
        }

        return $query;
    }

    protected function getDbFieldLabel(string $fieldName, string $defaultLabel): string
    {
        try {
            return DB::table('field_labels')->where('field_name', $fieldName)->value('label') ?: $defaultLabel;
        } catch (\Throwable $e) {
            return $defaultLabel;
        }
    }

    private function deleteTaskRecords(Collection $records): int
    {
        $taskIds = $records->pluck('id')->map(fn($id) => (int) $id)->filter()->values()->all();
        if ($taskIds === []) {
            return 0;
        }

        DB::transaction(function () use ($taskIds) {
            DB::table('task_assignments')->whereIn('task_id', $taskIds)->delete();
            DB::table('task_transfers')->whereIn('task_id', $taskIds)->delete();
            DB::table('task_verifications')->whereIn('task_id', $taskIds)->delete();
            DB::table('task_conversations')->whereIn('task_id', $taskIds)->delete();
            if (DB::getSchemaBuilder()->hasTable('reminders')) {
                DB::table('reminders')->whereIn('task_id', $taskIds)->delete();
            }
            if (DB::getSchemaBuilder()->hasTable('task_completion_requests')) {
                DB::table('task_completion_requests')->whereIn('task_id', $taskIds)->delete();
            }
            Task::whereIn('id', $taskIds)->delete();
        });

        return count($taskIds);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn() => $this->getTaskQuery())
            ->defaultSort('id', 'desc')
            ->actionsColumnLabel('Action')
            ->columns([
                TextColumn::make('title')
                    ->label($this->getDbFieldLabel('title', 'Task Title'))
                    ->searchable()->sortable()->weight(FontWeight::Bold)
                    ->icon('heroicon-o-clipboard-document-list')
                    ->action(fn(Task $record) => $this->dispatch('openTaskViewModal', $record->id))
                    ->extraAttributes(['class' => 'cursor-pointer text-primary-600 hover:underline dark:text-primary-400 text-[11px] sm:text-xs py-1 px-1 min-w-[120px] max-w-[160px] truncate']),

                TextColumn::make('creator.first_name')
                    ->label($this->getDbFieldLabel('creator_first_name', 'Assigned By'))
                    ->searchable()->sortable()->icon('heroicon-o-user-circle')
                    ->formatStateUsing(fn(Task $record) => $record->creator ? $this->formatUserName($record->creator) : 'N/A')
                    ->extraAttributes(['class' => 'text-[11px] sm:text-xs py-1 px-1 whitespace-nowrap']),

                TextColumn::make('assignedUsers')
                    ->label($this->getDbFieldLabel('assigned_users', 'Assigned To'))
                    ->icon('heroicon-o-users')
                    ->formatStateUsing(fn($state, Task $record) => $record->assignedUsers->isNotEmpty()
                        ? $record->assignedUsers->map(fn($u) => $this->formatUserName($u))->implode(', ')
                        : 'No users assigned')
                    ->extraAttributes(['class' => 'text-[11px] sm:text-xs py-1 px-1 min-w-[120px]']),

                TextColumn::make('transferred_trail')
                    ->label('Transfer History')
                    ->icon('heroicon-o-arrow-path-rounded-square')
                    ->state(fn(?Task $record): string => $record ? $this->getTaskTransferDisplay($record) : '-')
                    ->extraAttributes(['class' => 'text-[11px] text-gray-500 py-1 px-1 whitespace-nowrap']),

                TextColumn::make('due_date')
                    ->label($this->getDbFieldLabel('due_date', 'Due Date'))
                    ->sortable()->icon('heroicon-o-calendar-days')
                    ->formatStateUsing(fn($state) => blank($state) ? 'Non' : Carbon::parse($state)->format('d-m-Y H:i'))
                    ->extraAttributes(['class' => 'text-xs py-1 px-1 whitespace-nowrap']),

                TextColumn::make('category.name')
                    ->label($this->getDbFieldLabel('category_name', 'Category'))
                    ->icon('heroicon-o-tag')->sortable()->placeholder('No Category')
                    ->extraAttributes(['class' => 'text-xs py-1 px-1 whitespace-nowrap']),

                TextColumn::make('priority')
                    ->label($this->getDbFieldLabel('priority', 'Priority'))
                    ->badge()->sortable()->icon('heroicon-o-exclamation-circle')
                    ->color(fn(string $state): string => match ($state) {
                        'low' => 'success',
                        'medium' => 'info',
                        'high' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn($state) => Str::ucfirst($state))
                    ->extraAttributes(['class' => 'text-xs py-1 px-1 whitespace-nowrap']),

                TextColumn::make('status')
                    ->label('Status')->badge()->sortable()->icon('heroicon-o-arrow-path-rounded-square')
                    ->color(fn(string $state): string => match ($state) {
                        'pending' => 'warning',
                        'in_progress' => 'info',
                        'completed' => 'success',
                        'canceled' => 'gray',
                        default => 'warning',
                    })
                    ->formatStateUsing(fn(string $state) => Str::headline($state))
                    ->extraAttributes(['class' => 'text-xs py-1 px-1 whitespace-nowrap']),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'pending' => 'Pending',
                    'in_progress' => 'In Progress',
                    'completed' => 'Completed',
                    'canceled' => 'Canceled',
                ]),
                SelectFilter::make('priority')->options(['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']),
                SelectFilter::make('review_action')
                    ->label('Review Type')
                    ->options([
                        'assigned_me' => 'Assign To Me',
                        'review_task' => 'Review Task',
                        'request_for_review' => 'Request For Review',
                    ])
                    ->query(fn(Builder $query, array $data) => $this->applyReviewActionFilter($query, $data['value'] ?? null)),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->filtersTriggerAction(fn(Action $action) => $action->button()->label('Filters')->icon('heroicon-m-funnel'))
            ->actions([
                Action::make('assigned_me_label')
                    ->label('Assign Me')->link()->disabled()->color('gray')
                    ->visible(fn(?Task $record): bool => $record !== null && $this->resolveReviewActionState($record) === 'assigned_me')
                    ->extraAttributes(['class' => 'cursor-default text-xs font-medium text-gray-500 pointer-events-none select-none']),

                Action::make('verify_task')
                    ->label(fn(?Task $record): string => ($record && $this->resolveReviewActionState($record) === 'request_for_review')
                        ? 'Request For Review'
                        : 'Review Task')
                    ->button()->size(ActionSize::ExtraSmall)
                    ->color(fn(?Task $record): string => ($record && $this->resolveReviewActionState($record) === 'request_for_review')
                        ? 'success'
                        : 'info')
                    ->icon('heroicon-o-shield-check')
                    ->visible(function (?Task $record): bool {
                        if (!$record || $this->resolveReviewActionState($record) === 'assigned_me') {
                            return false;
                        }
                        $user = Auth::user();
                        if (!$user) {
                            return false;
                        }
                        $authId = (int) $user->id;
                        $role = strtolower($user->role ?? 'employee');
                        $creatorId = (int) ($record->creator?->id ?? $record->user_id);
                        return $authId === $creatorId
                            || in_array($authId, $this->getTaskAssigneeIds($record), true)
                            || in_array($role, ['super-admin', 'admin', 'manager'], true);
                    })
                    ->modalHeading(fn(Task $record) => 'Task Verification & Transfer - ' . $record->title)
                    ->modalWidth('lg')
                    ->modalSubmitActionLabel(function (Task $record): string {
                        $transferTarget = $this->mountedTableActionData['transfer_to_user_id'] ?? null;
                        if (filled($transferTarget)) {
                            return 'Submit Transfer Task';
                        }

                        $authId = (int) Auth::id();
                        $creatorId = (int) ($record->creator?->id ?? $record->user_id);
                        $hasPending = $this->hasPendingTransferRequest($record)
                            || (($this->getLatestVerification($record)?->approval_status ?? null) === 'pending');

                        if ($authId === $creatorId && $hasPending) {
                            return 'Submit Approval Decision';
                        }
                        if ($authId !== $creatorId && in_array($authId, $this->getTaskAssigneeIds($record), true)) {
                            return $hasPending ? 'Close' : 'Submit Request';
                        }
                        return 'Close';
                    })
                    ->fillForm(fn(Task $record): array => [
                        'change_user_reason' => $this->getLatestVerification($record)?->change_user_reason ?? '',
                        'status' => $this->getLatestVerification($record)?->status ?? 'pending',
                        'approval_decision' => 'approve',
                        'transfer_approval_decision' => 'approve',
                        'transfer_to_user_id' => null,
                        'transfer_reason' => '',
                    ])
                    ->form(function (Task $record): array {
                        $authId = (int) Auth::id();
                        $creatorId = (int) ($record->creator?->id ?? $record->user_id);
                        $assigneeIds = $this->getTaskAssigneeIds($record);
                        $isCreator = ($authId === $creatorId);
                        $isAssignee = (!$isCreator) && in_array($authId, $assigneeIds, true);

                        $existing = $this->getLatestVerification($record);
                        $hasPendingVerification = $existing && (($existing->approval_status ?? null) === 'pending');
                        $latestTransfer = $this->getLatestTransfer($record);
                        $hasPendingTransfer = $this->hasPendingTransferRequest($record);

                        $isPendingVerificationApproval = $isCreator && $hasPendingVerification;
                        $isPendingTransferApproval = $isCreator && $hasPendingTransfer;

                        $canAssigneeSubmit = $isAssignee && !$hasPendingVerification && !$hasPendingTransfer;
                        $canEditStatusSelect = $canAssigneeSubmit;
                        $canEditReasonNotes = $canAssigneeSubmit || $isPendingVerificationApproval;
                        $isPendingTask = strtolower((string) $record->status) === 'pending';
                        $canTransfer = ($isCreator || $isAssignee) && $isPendingTask && !$hasPendingTransfer && !$hasPendingVerification;

                        $schema = [];

                        if ($hasPendingTransfer && $latestTransfer) {
                            $fromUser = User::find((int) ($latestTransfer->from_user_id ?? 0));
                            $toUser = User::find((int) ($latestTransfer->to_user_id ?? 0));

                            $schema[] = Placeholder::make('transfer_meta')
                                ->label('Pending Transfer Request')
                                ->content(fn() => 'From: ' . $this->formatUserName($fromUser)
                                    . ' → To: ' . $this->formatUserName($toUser)
                                    . ' | Note: ' . (string) ($latestTransfer->transfer_notes ?? '-'));

                            if ($isPendingTransferApproval) {
                                $schema[] = Select::make('transfer_approval_decision')
                                    ->label('Transfer Approval Action')
                                    ->options([
                                        'approve' => 'Approve Transfer (Create Task for Target User)',
                                        'reject' => 'Reject Transfer',
                                    ])
                                    ->default('approve')->required()->native(true);
                            }
                        }

                        if ($existing) {
                            $requesterName = !empty($existing->requested_by)
                                ? $this->formatUserName(User::find((int) $existing->requested_by))
                                : 'None';

                            $schema[] = Placeholder::make('request_meta')
                                ->label('Latest Request Info')
                                ->content(fn() => 'Requested By: ' . $requesterName
                                    . ' | Status: ' . strtoupper((string) ($existing->status ?? 'pending'))
                                    . ' | Approval: ' . strtoupper((string) ($existing->approval_status ?? 'none')));
                        }

                        if ($isPendingVerificationApproval) {
                            $schema[] = Select::make('approval_decision')
                                ->label('Verification Approval Action')
                                ->options(['approve' => 'Approve Requested Status', 'reject' => 'Reject Requested Status'])
                                ->default('approve')->required()->native(true);
                        }

                        $schema[] = Textarea::make('change_user_reason')
                            ->label('Reason / Notes')
                            ->placeholder('Enter reason for option selection...')
                            ->visible(fn(Get $get) => blank($get('transfer_to_user_id')))
                            ->required(fn(Get $get) => $canEditReasonNotes && blank($get('transfer_to_user_id')))
                            ->disabled(!$canEditReasonNotes)->maxLength(1000)->rows(3);

                        $schema[] = Select::make('status')
                            ->label('Select Verification Option')
                            ->live()
                            ->options(['pending' => 'Pending', 'verified' => 'Verified', 'hold' => 'Hold', 'cancel' => 'Cancel'])
                            ->default('pending')
                            ->visible(fn(Get $get) => blank($get('transfer_to_user_id')))
                            ->required(fn(Get $get) => $canEditStatusSelect && blank($get('transfer_to_user_id')))
                            ->disabled(!$canEditStatusSelect)->native(true);

                        if ($canTransfer) {
                            $schema[] = Select::make('transfer_to_user_id')
                                ->label('Transfer Task To (Optional)')
                                ->live()
                                ->options(fn() => User::where('id', '!=', Auth::id())->pluck('first_name', 'id'))
                                ->visible(fn(Get $get) => ($get('status') ?? 'pending') === 'pending')
                                ->native(true)->nullable();

                            $schema[] = Textarea::make('transfer_reason')
                                ->label('Transfer Reason')
                                ->placeholder('Enter reason for transferring task to someone else...')
                                ->rows(2)
                                ->required(fn(Get $get) => ($get('status') ?? 'pending') === 'pending' && filled($get('transfer_to_user_id')))
                                ->visible(fn(Get $get) => ($get('status') ?? 'pending') === 'pending' && filled($get('transfer_to_user_id')));
                        }

                        return $schema;
                    })
                    ->action(function (Task $record, array $data): void {
                        $authId = (int) Auth::id();
                        $currentUser = Auth::user();
                        $creatorId = (int) ($record->creator?->id ?? $record->user_id);
                        $assigneeIds = $this->getTaskAssigneeIds($record);

                        $isCreator = ($authId === $creatorId);
                        $isAssignee = (!$isCreator) && in_array($authId, $assigneeIds, true);
                        $isPendingTask = strtolower((string) $record->status) === 'pending';

                        $existing = $this->getLatestVerification($record);
                        $hasPendingVerification = $existing && (($existing->approval_status ?? null) === 'pending');
                        $isPendingVerificationApproval = $isCreator && $hasPendingVerification;

                        $latestTransfer = $this->getLatestTransfer($record);
                        $hasPendingTransfer = $this->hasPendingTransferRequest($record);
                        $isPendingTransferApproval = $isCreator && $hasPendingTransfer;

                        if (!$isCreator && !$isAssignee) {
                            Notification::make()->title('Read-Only Access')->warning()->send();
                            return;
                        }

                        if ($isAssignee && ($hasPendingVerification || $hasPendingTransfer)) {
                            Notification::make()->title('Request Already Pending')->info()->send();
                            return;
                        }

                        DB::transaction(function () use (
                            $record,
                            $data,
                            $authId,
                            $currentUser,
                            $isCreator,
                            $isAssignee,
                            $isPendingTask,
                            $isPendingVerificationApproval,
                            $isPendingTransferApproval,
                            $hasPendingVerification,
                            $hasPendingTransfer,
                            $latestTransfer,
                            $existing,
                            $creatorId
                        ) {
                            $schema = DB::getSchemaBuilder();

                            if ($isPendingTransferApproval && $latestTransfer && isset($data['transfer_approval_decision'])) {
                                $toUserId = (int) ($latestTransfer->to_user_id ?? 0);
                                $fromUserId = (int) ($latestTransfer->from_user_id ?? $authId);
                                $creatorUser = User::find($creatorId) ?? $currentUser;
                                $fromUser = User::find($fromUserId) ?? $currentUser;
                                $toUser = User::find($toUserId);

                                if ($data['transfer_approval_decision'] === 'reject') {
                                    $updateData = [
                                        'remark' => '[REJECTED_TRANSFER] Rejected by ' . $this->formatUserName($creatorUser),
                                        'updated_at' => now(),
                                    ];
                                    if ($schema->hasColumn('task_transfers', 'approval_status')) {
                                        $updateData['approval_status'] = 'rejected';
                                    }
                                    if ($schema->hasColumn('task_transfers', 'status')) {
                                        $updateData['status'] = 'rejected';
                                    }
                                    DB::table('task_transfers')->where('id', $latestTransfer->id)->update($updateData);
                                    Notification::make()->title('Transfer Rejected')->warning()->send();
                                    return;
                                }

                                $newTask = Task::create([
                                    'title' => $record->title,
                                    'description' => $record->description,
                                    'user_id' => $creatorId,
                                    'category_id' => $record->category_id,
                                    'priority' => $record->priority,
                                    'status' => 'pending',
                                    'due_date' => $record->due_date,
                                    'label_id' => $record->label_id,
                                ]);

                                if ($toUserId > 0) {
                                    DB::table('task_assignments')->insert(['task_id' => $newTask->id, 'user_id' => $toUserId]);
                                }

                                $reason = preg_match('/Reason:\s*(.+)$/i', (string) ($latestTransfer->transfer_notes ?? ''), $m)
                                    ? trim($m[1])
                                    : '';

                                $approvedNote = $this->formatUserName($creatorUser)
                                    . ' Transfer Task ' . $this->formatUserName($fromUser)
                                    . ' → ' . $this->formatUserName($toUser)
                                    . ($reason !== '' ? '. Reason: ' . $reason : '');

                                $updateData = [
                                    'transfer_notes' => $approvedNote,
                                    'remark' => '[APPROVED_TRANSFER] New Task #' . $newTask->id,
                                    'updated_at' => now(),
                                ];
                                if ($schema->hasColumn('task_transfers', 'approval_status')) {
                                    $updateData['approval_status'] = 'approved';
                                }
                                if ($schema->hasColumn('task_transfers', 'status')) {
                                    $updateData['status'] = 'approved';
                                }
                                DB::table('task_transfers')->where('id', $latestTransfer->id)->update($updateData);

                                DB::table('task_conversations')->insert([
                                    'task_id' => $record->id,
                                    'user_id' => $authId,
                                    'message' => $approvedNote . ' (New Task #' . $newTask->id . ' created).',
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);

                                if ($toUser && $creatorUser) {
                                    $this->notifyNewTaskCreated($newTask, $creatorUser, $toUser, $approvedNote);
                                }

                                Notification::make()->title('Transfer Approved')->success()->send();
                                return;
                            }

                            $selectedOption = $existing?->status ?? ($data['status'] ?? 'pending');
                            if (!$hasPendingTransfer && !$hasPendingVerification && !empty($data['transfer_to_user_id']) && $isPendingTask && $selectedOption === 'pending') {
                                $newUserId = (int) $data['transfer_to_user_id'];
                                $newUser = User::find($newUserId);
                                $reason = trim((string) ($data['transfer_reason'] ?? ''));

                                $transferNote = 'Transferred from ' . $this->formatUserName($currentUser)
                                    . ' to ' . $this->formatUserName($newUser)
                                    . '. Reason: ' . $reason;

                                $insertData = [
                                    'task_id' => $record->id,
                                    'from_user_id' => $authId,
                                    'to_user_id' => $newUserId,
                                    'transfer_notes' => $transferNote,
                                    'remark' => '[PENDING_TRANSFER] ' . $reason,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ];
                                if ($schema->hasColumn('task_transfers', 'approval_status')) {
                                    $insertData['approval_status'] = 'pending';
                                }
                                if ($schema->hasColumn('task_transfers', 'status')) {
                                    $insertData['status'] = 'pending';
                                }
                                DB::table('task_transfers')->insert($insertData);

                                DB::table('task_conversations')->insert([
                                    'task_id' => $record->id,
                                    'user_id' => $authId,
                                    'message' => 'Transfer request sent to creator for ' . $this->formatUserName($newUser) . '. Reason: ' . $reason,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);

                                Notification::make()->title('Transfer Request Sent')->info()->send();
                                return;
                            }

                            if ($isPendingVerificationApproval && isset($data['approval_decision'])) {
                                $requestedOption = (string) ($existing?->status ?? 'pending');
                                $reason = trim((string) ($data['change_user_reason'] ?? ($existing?->change_user_reason ?? '')));

                                if ($data['approval_decision'] === 'reject') {
                                    DB::table('task_verifications')->updateOrInsert(
                                        ['task_id' => $record->id],
                                        ['change_user_reason' => $reason, 'status' => 'pending', 'approval_status' => 'rejected', 'updated_at' => now()]
                                    );
                                    $record->update(['status' => 'pending']);
                                    Notification::make()->title('Request Rejected')->warning()->send();
                                } else {
                                    $mappedTaskStatus = match ($requestedOption) {
                                        'verified' => 'completed',
                                        'hold' => 'in_progress',
                                        'cancel' => 'pending',
                                        default => 'pending',
                                    };
                                    DB::table('task_verifications')->updateOrInsert(
                                        ['task_id' => $record->id],
                                        ['change_user_reason' => $reason, 'status' => $requestedOption, 'approval_status' => 'approved', 'created_by' => $authId, 'updated_at' => now()]
                                    );
                                    $record->update(['status' => $mappedTaskStatus]);
                                    Notification::make()->title('Verification Approved')->success()->send();
                                }
                                return;
                            }

                            if ($isAssignee && !$hasPendingVerification && !empty($data['status'])) {
                                $reason = trim((string) ($data['change_user_reason'] ?? ''));
                                DB::table('task_verifications')->updateOrInsert(
                                    ['task_id' => $record->id],
                                    [
                                        'change_user_reason' => $reason,
                                        'status' => $data['status'],
                                        'approval_status' => 'pending',
                                        'requested_by' => $authId,
                                        'created_by' => $creatorId,
                                        'updated_at' => now(),
                                        'created_at' => $existing?->created_at ?? now(),
                                    ]
                                );
                                Notification::make()->title('Request Sent to Creator')->info()->send();
                            }
                        });

                        $this->transferCache = [];
                        $this->dispatch('$refresh');
                    }),

                Action::make('task_chat')
                    ->label('Comment')->iconButton()->tooltip('Comment')->size(ActionSize::ExtraSmall)->color('gray')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->modalHeading(fn(Task $record) => 'Task Chat - ' . $record->title)
                    ->modalWidth('xl')->modalSubmitActionLabel('Send')
                    ->form([Textarea::make('message')->label('Message')->required()->maxLength(1000)->rows(2)])
                    ->modalContent(fn(Task $record) => view('livewire.task-chat-messages', [
                        'messages' => TaskConversation::with('user')->where('task_id', $record->id)->latest()->limit(50)->get()->reverse(),
                    ]))
                    ->action(fn(Task $record, array $data) => $this->sendTaskMessage($record, $data['message'])),

                Action::make('edit_task')
                    ->label('Edit')->iconButton()->tooltip('Edit')->size(ActionSize::ExtraSmall)->color('warning')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn() => strtolower(Auth::user()?->role ?? '') === 'super-admin')
                    ->action(fn(Task $record) => $this->dispatch('openTaskDetailsModal', taskId: $record->id)),

                Action::make('delete_task')
                    ->label('Delete')->iconButton()->tooltip('Delete')->size(ActionSize::ExtraSmall)->color('danger')
                    ->icon('heroicon-o-trash')->requiresConfirmation()
                    ->modalHeading(fn(Task $record) => 'Delete Task - ' . $record->title)
                    ->modalSubmitActionLabel('Yes')->modalCancelActionLabel('No')
                    ->visible(fn() => strtolower(Auth::user()?->role ?? '') === 'super-admin')
                    ->action(function (Task $record): void {
                        $this->deleteTaskRecords(new Collection([$record]));
                        Notification::make()->title('Task Deleted Successfully')->success()->send();
                        $this->dispatch('$refresh');
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_delete_tasks')
                        ->label('Delete Selected')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->modalHeading('Delete Selected Tasks')->modalSubmitActionLabel('Yes')->modalCancelActionLabel('No')
                        ->visible(fn() => strtolower(Auth::user()?->role ?? '') === 'super-admin')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $deletedCount = $this->deleteTaskRecords($records);
                            Notification::make()->title('Selected Tasks Deleted')->body($deletedCount . ' task(s) deleted.')->success()->send();
                            $this->dispatch('$refresh');
                        }),
                ]),
            ])
            ->striped();
    }

    public function sendTaskMessage(Task $task, string $message): void
    {
        DB::table('task_conversations')->insert([
            'task_id' => $task->id,
            'user_id' => Auth::id(),
            'message' => trim($message),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Notification::make()->title('Message sent')->success()->send();
        $this->dispatch('$refresh');
    }

    public function render(): View|Factory
    {
        $title = match ($this->taskView) {
            'my_tasks' => 'My Task List',
            'assigned_to_others' => 'Assigned Task List',
            default => 'All Tasks List',
        };

        return view('livewire.task-table', ['title' => $title]);
    }
}
