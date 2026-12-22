<?php

namespace App\Jobs;

use App\Mail\DueDateEmail;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendDueDateNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public Task $task;
    public mixed $dueDate;
    /** @var array<int, string> */
    public array $channel;

    /**
     * @param array<int, string> $channel
     */
    public function __construct(Task $task, array $channel, mixed $dueDate)
    {
        $this->task = $task;
        $this->channel = $channel;
        $this->dueDate = $dueDate;
    }

    public function handle(): void
    {
        $freshTask = Task::with('assignedUsers')->find($this->task->id) ?? $this->task;

        if ($freshTask->status === 'completed') {
            Log::info("Due date notification skipped: Task '{$freshTask->title}' is completed.");
            return;
        }

        $assignedUsers = $freshTask->assignedUsers->unique('id');

        $taskDueDate = $freshTask->due_date instanceof Carbon
            ? $freshTask->due_date->format('Y-m-d H:i:s')
            : (filled($freshTask->due_date) ? Carbon::parse((string) $freshTask->due_date)->format('Y-m-d H:i:s') : null);

        $dispatchedDueDate = $this->dueDate instanceof Carbon
            ? $this->dueDate->format('Y-m-d H:i:s')
            : (filled($this->dueDate) ? Carbon::parse((string) $this->dueDate)->format('Y-m-d H:i:s') : null);

        if ($taskDueDate !== $dispatchedDueDate) {
            Log::info("Due date notification skipped: Due date updated for task '{$freshTask->title}' (DB: {$taskDueDate}, Dispatched: {$dispatchedDueDate}).");
            return;
        }

        foreach ($assignedUsers as $user) {
            if (in_array('email', $this->channel, true) && filled($user->email)) {
                Mail::to($user->email)->send(new DueDateEmail($freshTask, $user));
                Log::info("Due date email sent to {$user->email} for task '{$freshTask->title}'");
            }

            if (in_array('SMS', $this->channel, true)) {
                $phone = $user->phone_number ?? $user->mobile_number ?? 'N/A';
                Log::info("SMS : Due date SMS check for {$phone} on task '{$freshTask->title}'");
            }
        }
    }
}
