<?php

namespace App\Jobs;

use App\Mail\TaskStatusUpdateMail;
use App\Models\Task;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendTaskUpdateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 60;

    public Task $task;
    public User $user;
    public string $remark;

    public function __construct(Task $task, User $user, string $remark)
    {
        $this->task = $task;
        $this->user = $user;
        $this->remark = $remark;
    }

    public function handle(): void
    {
        if (blank($this->user->email)) {
            Log::warning('Task Update Mail skipped: user email missing.', [
                'task_id' => $this->task->id,
                'user_id' => $this->user->id,
            ]);
            return;
        }

        try {
            Log::info('Task Update Job Started', [
                'email' => $this->user->email,
            ]);

            Mail::to($this->user->email)
                ->send(
                    new TaskStatusUpdateMail(
                        $this->task,
                        $this->user,
                        $this->remark
                    )
                );

            Log::info('Task Update Mail Sent Successfully', [
                'task_id' => $this->task->id,
                'email' => $this->user->email,
            ]);
        } catch (\Throwable $e) {
            Log::error('Task Update Mail Failed', [
                'task_id' => $this->task->id,
                'email' => $this->user->email,
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);

            throw $e;
        }
    }
}
