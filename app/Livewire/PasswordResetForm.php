<?php

namespace App\Livewire;

use App\Models\PasswordResetToken;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.login')]
#[Title('Reset Password | TMS')]
class PasswordResetForm extends Component
{
    public string $email = '';

    public string $token = '';

    public string $password = '';

    public string $password_confirmation = '';

    public int $expirationMinutes = 60;

    public function mount(string $token): void
    {
        $this->token = trim($token);

        $emailQuery = request()->query('email', '');
        $resolvedEmail = is_string($emailQuery) ? Str::lower(trim($emailQuery)) : '';

        // Fallback: if email query is missing, resolve email from matching hashed token record
        if ($resolvedEmail === '' && $this->token !== '') {
            $tokenRecord = PasswordResetToken::query()
                ->where('token', hash('sha256', $this->token))
                ->orderByDesc('created_at')
                ->first();

            if ($tokenRecord && ! empty($tokenRecord->email)) {
                $resolvedEmail = Str::lower(trim((string) $tokenRecord->email));
            }
        }

        $this->email = $resolvedEmail;

        if (! $this->hasValidToken()) {
            session()->flash('errormessage', 'The reset link is invalid or has expired. Please request a new one.');
            $this->redirect(route('forget.password'), navigate: true);
        }
    }

    public function resetPassword(): void
    {
        $this->email = Str::lower(trim($this->email));
        $this->token = trim($this->token);

        $this->validate([
            'email' => ['required', 'email', 'max:100'],
            'password' => [
                'required',
                'min:8',
                'max:255',
                'regex:/[A-Z]/',
                'regex:/[a-z]/',
                'regex:/[!@#$%^&*()_+\-=\[\]{}|\\:;,.<>\/?~]/',
            ],
            'password_confirmation' => ['required', 'same:password'],
        ], [
            'email.required' => 'Email address is required.',
            'email.email' => 'Please enter a valid email address.',
            'password.required' => 'Please enter the new password.',
            'password.min' => 'The password must be at least 8 characters long.',
            'password.regex' => 'The password must include at least one uppercase letter, one lowercase letter, and one special character.',
            'password_confirmation.required' => 'Please confirm the password.',
            'password_confirmation.same' => 'The password confirmation does not match the password.',
        ]);

        if (! $this->hasValidToken()) {
            session()->flash('errormessage', 'Invalid or expired reset link. Please request a new one.');
            $this->redirect(route('forget.password'), navigate: true);

            return;
        }

        /** @var User|null $user */
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$this->email])
            ->where('status', 1)
            ->first();

        if (! $user) {
            $this->addError('email', 'Active user account not found.');
            return;
        }

        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'password' => Hash::make($this->password),
                'remember_token' => Str::random(60),
            ])->save();

            PasswordResetToken::query()
                ->whereRaw('LOWER(email) = ?', [$this->email])
                ->delete();
        });

        session()->flash('successmessage', 'Your password has been reset successfully.');

        $this->redirect(route('login'), navigate: true);
    }

    protected function hasValidToken(): bool
    {
        if ($this->email === '' || $this->token === '') {
            return false;
        }

        $hashedToken = hash('sha256', $this->token);

        /** @var PasswordResetToken|null $record */
        $record = PasswordResetToken::query()
            ->whereRaw('LOWER(email) = ?', [$this->email])
            ->where('token', $hashedToken)
            ->first();

        if (! $record || ! $record->created_at) {
            return false;
        }

        return ! Carbon::parse($record->created_at)
            ->addMinutes($this->expirationMinutes)
            ->isPast();
    }

    public function render(): View
    {
        return view('livewire.password-reset-form');
    }
}
