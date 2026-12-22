<?php

namespace App\Livewire;

use App\Models\Group;
use App\Models\User;
use App\Support\TaskUrlCipher;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Group Performance | TMS')]
class GroupPerformance extends Component
{
    public ?Group $group = null;
    public string $groupName = 'Unknown Group';

    /** @var array<int, array<string, mixed>> */
    public array $users = [];

    public function mount(int|string|null $cipher = null, int|string|null $id = null): void
    {
        /** @var User|null $authUser */
        $authUser = Auth::user();
        if (! $authUser) {
            abort(403, 'Unauthorized action.');
        }

        $groupId = $this->resolveGroupId($cipher ?? $id);
        abort_if($groupId === null, 404);

        $authUserId = (int) $authUser->id;
        $role = $authUser->role ?? 'user';
        $isUser = ($role === 'user');

        if ($isUser) {
            $hasAccess = Group::query()->where('id', $groupId)
                ->whereHas('tasks.taskAssignments', function ($query) use ($authUserId) {
                    $query->where('user_id', $authUserId);
                })
                ->exists();

            abort_if(! $hasAccess, 403);
        }

        /** @var Group $group */
        $group = Group::query()->with([
            'users' => function ($query) use ($isUser, $authUserId) {
                $query->when($isUser, function ($q) use ($authUserId) {
                    $q->where('users.id', $authUserId);
                })
                    ->whereHas('tasks')
                    ->with([
                        'tasks' => function ($taskQuery) use ($isUser, $authUserId) {
                            $taskQuery->select('tasks.id', 'tasks.status')
                                ->when($isUser, function ($q) use ($authUserId) {
                                    $q->whereHas('taskAssignments', function ($subQ) use ($authUserId) {
                                        $subQ->where('user_id', $authUserId);
                                    });
                                });
                        }
                    ]);
            }
        ])
            ->where('id', $groupId)
            ->firstOrFail();

        $this->group = $group;
        $this->groupName = $this->group->label ?? $this->group->name ?? 'Unknown Group';

        $this->users = $this->group->users->map(function ($user) {
            /** @var User $user */
            $completedTasks = $user->tasks->where('status', 'completed')->count();
            $inProgressTasks = $user->tasks->where('status', 'in_progress')->count();
            $pendingTasks = $user->tasks->where('status', 'pending')->count();
            $totalTasks = $user->tasks->count();

            $fullName = trim($user->first_name . ' ' . $user->last_name);
            if (empty($fullName)) {
                $fullName = $user->name ?? 'User';
            }

            return [
                'id' => $user->id,
                'name' => $fullName,
                'completed' => $completedTasks,
                'in_progress' => $inProgressTasks,
                'pending' => $pendingTasks,
                'total' => $totalTasks,
                'percentage' => $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0,
            ];
        })->toArray();
    }

    private function resolveGroupId(int|string|null $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        $decoded = TaskUrlCipher::decode($value, context: 'group_detail');
        $rawId = $decoded['group_id'] ?? $decoded['id'] ?? null;

        if ($rawId !== null && is_scalar($rawId) && ctype_digit((string) $rawId)) {
            return (int) $rawId;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }

    public function render(): View
    {
        return view('livewire.group-performance');
    }
}
