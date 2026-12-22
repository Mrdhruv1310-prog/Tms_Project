<?php

namespace App\Jobs;

use App\Models\Task;
use App\Models\User;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SendTaskWhatsAppJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 60;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public Task $task;
    public User $user;

    public function __construct(Task $task, User $user)
    {
        $this->task = $task;
        $this->user = $user;
    }

    public function handle(WhatsAppService $whatsAppService): void
    {
        $phoneNumber = $this->user->phone_number ?? $this->user->mobile_number ?? null;

        if (blank($phoneNumber)) {
            Log::warning('SendTaskWhatsAppJob skipped: user phone missing.', [
                'task_id' => $this->task->id,
                'user_id' => $this->user->id,
            ]);
            return;
        }

        $userName = trim(($this->user->first_name ?? '') . ' ' . ($this->user->last_name ?? ''));
        if (blank($userName)) {
            $userName = $this->user->name ?? 'User';
        }

        $dueDate = filled($this->task->due_date)
            ? Carbon::parse($this->task->due_date)->format('d/m/Y h:i A')
            : 'Not Set';

        $status = ucfirst(str_replace('_', ' ', (string) ($this->task->status ?? 'Pending')));

        $result = $whatsAppService->sendTaskAssigned(
            (string) $phoneNumber,
            (string) $userName,
            (string) ($this->task->title ?? 'Task'),
            ucfirst((string) ($this->task->priority ?? 'Normal')),
            $dueDate,
            $status
        );

        if (! ($result['success'] ?? false)) {
            throw new RuntimeException(
                'SendTaskWhatsAppJob failed: ' . ($result['message'] ?? 'Unknown Meta WhatsApp Error')
            );
        }
    }
}
