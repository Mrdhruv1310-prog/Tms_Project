<?php

namespace App\Services;

use App\Mail\DueDateEmail;
use App\Mail\ReminderEmail;
use App\Mail\TaskAssignedMail;
use App\Mail\TaskStatusUpdateMail;
use App\Mail\TimeWiseReminderMail;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use ReflectionClass;

class TaskNotificationService
{
    /**
     * @param mixed $whatsAppService
     */
    public function __construct(
        protected $whatsAppService = null
    ) {}

    /**
     * 1. Task Create -> Mail + WhatsApp
     *
     * @param mixed $task
     * @param iterable<int, mixed> $users
     */
    public function notifyTaskCreated($task, iterable $users): void
    {
        $dueText = $this->formatDueDate($task->due_date ?? null);

        foreach ($users as $user) {
            $name = $this->resolveUserName($user);
            $mailMessage = "New Task Assigned: \"{$task->title}\". Priority: " . ucfirst($task->priority ?? 'medium') . ". Due Date & Time: {$dueText}.";
            $whatsAppMessage = "📌 *New Task Assigned*\n\nHello *{$name}*,\nA new task has been assigned to you:\n\n• *Title:* {$task->title}\n• *Priority:* " . ucfirst($task->priority ?? 'medium') . "\n• *Due Date & Time:* {$dueText}";

            $this->sendEmail($user, "New Task Assigned: {$task->title}", $mailMessage, 'created', $task);
            $this->sendWhatsApp($user, $whatsAppMessage);
        }
    }

    /**
     * 2. Task Reminder Before Due Date -> ONLY Mail (No WhatsApp)
     * Agar reminder_time ya reminder_unit empty/null hai toh kuch nahi bhejega.
     *
     * @param mixed $task
     * @param iterable<int, mixed> $users
     */
    public function notifyTaskReminder($task, iterable $users): void
    {
        $reminderTime = $task->reminder_time ?? null;
        $reminderUnit = strtolower((string) ($task->reminder_unit ?? ''));

        if ($reminderTime === null || $reminderTime === '' || (int) $reminderTime <= 0 || !in_array($reminderUnit, ['minutes', 'hours', 'days'], true)) {
            return;
        }

        $count = (int) $reminderTime;
        $unitSingular = match ($reminderUnit) {
            'minutes' => 'minute',
            'hours' => 'hour',
            'days' => 'day',
        };
        $unitLabel = $count === 1 ? "{$count} {$unitSingular}" : "{$count} {$reminderUnit}";
        $dueText = $this->formatDueDate($task->due_date ?? null);

        foreach ($users as $user) {
            $name = $this->resolveUserName($user);

            $reminderMessage = match ($reminderUnit) {
                'minutes' => "Reminder: Hello {$name}, your task \"{$task->title}\" is going to finish in {$unitLabel} (Due on {$dueText}). Please complete it before the due time.",
                'hours'   => "Reminder: Hello {$name}, your task \"{$task->title}\" is due in {$unitLabel} (Due on {$dueText}). Kindly review and finish it on time.",
                'days'    => "Reminder: Hello {$name}, your task \"{$task->title}\" is due in {$unitLabel} (Due on {$dueText}). Please plan ahead so it finishes on schedule.",
            };

            // Sirf Mail — WhatsApp bilkul nahi
            $this->sendEmail(
                $user,
                "Task Reminder ({$unitLabel} left): {$task->title}",
                $reminderMessage,
                'reminder',
                $task,
                $unitLabel
            );
        }
    }

    /**
     * 3. Task Due Date & Time -> Mail + WhatsApp
     *
     * @param mixed $task
     * @param iterable<int, mixed> $users
     */
    public function notifyTaskDueDate($task, iterable $users): void
    {
        $dueText = $this->formatDueDate($task->due_date ?? null);

        foreach ($users as $user) {
            $name = $this->resolveUserName($user);
            $mailMessage = "Due Date & Time Alert: Task \"{$task->title}\" due date & time is {$dueText}.";
            $whatsAppMessage = "⏰ *Task Due Date & Time Alert*\n\nHello *{$name}*,\nTask *\"{$task->title}\"* due date & time is:\n\n• *Due Date & Time:* {$dueText}\n• *Priority:* " . ucfirst($task->priority ?? 'medium');

            $this->sendEmail($user, "Due Date & Time: {$task->title}", $mailMessage, 'due_date', $task);
            $this->sendWhatsApp($user, $whatsAppMessage);
        }
    }

    /**
     * 4. Task Update -> Mail + WhatsApp (with Due Date & Time / Reminder changes)
     *
     * @param mixed $task
     * @param iterable<int, mixed> $users
     * @param array $changes
     */
    public function notifyTaskUpdated($task, iterable $users, array $changes = []): void
    {
        $dueText = $this->formatDueDate($task->due_date ?? null);
        $extraLines = [];
        $extraWhatsAppLines = [];

        if (!empty($changes['due_date_changed'])) {
            $extraLines[] = "Updated Due Date & Time: {$dueText}.";
            $extraWhatsAppLines[] = "• *Updated Due Date & Time:* {$dueText}";
        }

        if (!empty($changes['reminder_changed'])) {
            if (!empty($task->reminder_time) && !empty($task->reminder_unit)) {
                $reminderText = "{$task->reminder_time} {$task->reminder_unit} before due date";
                $extraLines[] = "Updated Reminder: {$reminderText} (Email only).";
                $extraWhatsAppLines[] = "• *Updated Reminder:* {$reminderText}";
            } else {
                $extraLines[] = "Reminder was removed.";
                $extraWhatsAppLines[] = "• *Reminder:* Removed";
            }
        }

        $extraMailText = empty($extraLines) ? '' : ' ' . implode(' ', $extraLines);
        $extraWaText = empty($extraWhatsAppLines) ? '' : "\n" . implode("\n", $extraWhatsAppLines);

        foreach ($users as $user) {
            $name = $this->resolveUserName($user);
            $mailMessage = "Task Updated: \"{$task->title}\" has been updated. Due Date & Time: {$dueText}.{$extraMailText}";
            $whatsAppMessage = "✏️ *Task Updated*\n\nHello *{$name}*,\nTask *\"{$task->title}\"* has been updated.\n\n• *Due Date & Time:* {$dueText}{$extraWaText}";

            $this->sendEmail($user, "Task Updated: {$task->title}", $mailMessage, 'updated', $task);
            $this->sendWhatsApp($user, $whatsAppMessage);
        }
    }

    /**
     * @param mixed $user
     * @param mixed $task
     */
    protected function sendEmail($user, string $subject, string $messageBody, string $type, $task, ?string $reminderWindow = null): void
    {
        if (empty($user->email)) {
            return;
        }

        $candidateClasses = match ($type) {
            'created'  => [TaskAssignedMail::class],
            'reminder' => [TimeWiseReminderMail::class, ReminderEmail::class],
            'due_date' => [DueDateEmail::class],
            'updated'  => [TaskStatusUpdateMail::class],
            default    => [],
        };

        try {
            foreach ($candidateClasses as $mailClass) {
                if (!class_exists($mailClass)) {
                    continue;
                }

                $mailable = $this->buildCompatibleMailable($mailClass, $task, $user, $subject, $messageBody, $reminderWindow);
                if ($mailable) {
                    Mail::to($user->email)->send($mailable);
                    return;
                }
            }

            // Fallback agar kisi existing Mailable ka constructor alag ho
            $fullBody = $messageBody
                . "\n\nTask: " . ($task->title ?? '')
                . (!empty($task->priority) ? "\nPriority: " . ucfirst((string) $task->priority) : '')
                . (!empty($task->due_date) ? "\nDue Date & Time: " . $this->formatDueDate($task->due_date) : '')
                . ($type === 'reminder' && !empty($reminderWindow) ? "\nReminder Before Due Date: " . $reminderWindow : '');

            Mail::raw($fullBody, function ($mail) use ($user, $subject) {
                $mail->to($user->email)->subject($subject);
            });
        } catch (\Throwable $e) {
            Log::error("Failed to send {$type} email to {$user->email}: " . $e->getMessage());
        }
    }

    /**
     * @param class-string<Mailable> $mailClass
     * @param mixed $task
     * @param mixed $user
     * @return object|null
     */
    protected function buildCompatibleMailable(
        string $mailClass,
        $task,
        $user,
        string $subject,
        string $messageBody,
        ?string $reminderWindow
    ) {
        $ref = new ReflectionClass($mailClass);
        $constructor = $ref->getConstructor();

        if (!$constructor) {
            return $ref->newInstance();
        }

        $args = [];
        foreach ($constructor->getParameters() as $param) {
            $paramName = strtolower($param->getName());
            $type = $param->getType();
            $typeName = $type && method_exists($type, 'getName') ? $type->getName() : null;

            if (str_contains($paramName, 'task')) {
                $args[] = $task;
            } elseif (str_contains($paramName, 'user')) {
                $args[] = $user;
            } elseif (str_contains($paramName, 'subject')) {
                $args[] = $subject;
            } elseif (str_contains($paramName, 'window') || str_contains($paramName, 'reminder')) {
                $args[] = $reminderWindow ?? $messageBody;
            } elseif (str_contains($paramName, 'message') || str_contains($paramName, 'body')) {
                $args[] = $messageBody;
            } elseif ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
            } elseif ($param->allowsNull()) {
                $args[] = null;
            } elseif ($typeName === 'string') {
                $args[] = $messageBody;
            } elseif ($typeName === 'array') {
                $args[] = [];
            } else {
                $args[] = $task;
            }
        }

        return $ref->newInstanceArgs($args);
    }

    /**
     * @param mixed $user
     */
    protected function sendWhatsApp($user, string $message): void
    {
        if (!$this->whatsAppService) {
            return;
        }

        $phone = $user->phone ?? $user->mobile ?? $user->whatsapp_number ?? null;
        if (empty($phone)) {
            return;
        }

        try {
            if (method_exists($this->whatsAppService, 'sendMessage')) {
                $this->whatsAppService->sendMessage($phone, $message);
            } elseif (method_exists($this->whatsAppService, 'send')) {
                $this->whatsAppService->send($phone, $message);
            }
        } catch (\Throwable $e) {
            Log::error("Failed to send WhatsApp message to {$phone}: " . $e->getMessage());
        }
    }

    /**
     * @param mixed $user
     * @return string
     */
    protected function resolveUserName($user): string
    {
        $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
        return $fullName !== '' ? $fullName : ($user->name ?? 'User');
    }

    /**
     * @param mixed $dueDate
     * @return string
     */
    protected function formatDueDate($dueDate): string
    {
        if (empty($dueDate)) {
            return 'Not Set';
        }

        try {
            return Carbon::parse($dueDate)->format('d/m/Y h:i A');
        } catch (\Throwable $e) {
            return (string) $dueDate;
        }
    }
}
