<?php

namespace App\Livewire;

use App\Mail\SendResetPasswordEmail;
use App\Models\PasswordResetToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.login')]
#[Title('Forget Password | TMS')]
class ForgetPasswordForm extends Component
{
    public string $email = '';

    public bool $submitted = false;

    public int $retryAfter = 0;

    public bool $isRateLimited = false;

    protected function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc,dns', 'max:100'],
        ];
    }

    protected function messages(): array
    {
        return [
            'email.required' => 'Please enter the email address.',
            'email.email' => 'Please enter a valid email address.',
            'email.max' => 'Email address is too long.',
        ];
    }

    public function finishCountdown(): void
    {
        $this->retryAfter = 0;
        $this->isRateLimited = false;
    }

    private function notifyUser(string $message, string $type = 'success'): void
    {
        $this->dispatch('notify', ['message' => $message, 'type' => $type]);
    }

    public function forgotPassword(Request $request): void
    {
        $this->submitted = true;
        $this->validate();

        $normalizedEmail = Str::lower(trim($this->email));
        $throttleKey = Str::transliterate('forgot_password|' . $normalizedEmail . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = max(1, RateLimiter::availableIn($throttleKey));
            $this->retryAfter = $seconds;
            $this->isRateLimited = true;
            $this->dispatch('start-forgot-countdown', seconds: $seconds);
            $this->notifyUser("Too many requests. Please wait {$seconds}s.", 'error');
            return;
        }

        RateLimiter::hit($throttleKey, 60);

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->where('status', 1)
            ->first();

        if (! $user) {
            $this->addError('email', 'Invalid credentials!');
            return;
        }

        $token = Str::random(64);

        DB::transaction(function () use ($user, $token): void {
            PasswordResetToken::query()->where('email', $user->email)->delete();

            PasswordResetToken::query()->create([
                'email' => $user->email,
                'token' => hash('sha256', $token),
                'created_at' => now(),
            ]);
        });

        try {
            Mail::to($user->email)->send(new SendResetPasswordEmail($user, $token));
            $this->notifyUser('Password reset link sent successfully.', 'success');
        } catch (\Throwable $e) {
            Log::error('Forgot Password Mail Error: ' . $e->getMessage());
            $this->notifyUser('Error in sending password reset email.', 'error');
        }
    }

    public function render()
    {
        return view('livewire.forget-password-form');
    }
}
