<?php

namespace App\Livewire\Forms;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * @method void dispatch(string $event, mixed ...$params)
 * @method mixed redirect(string $to, bool $navigate = false)
 * @method mixed redirectRoute(string $name, array $parameters = [], bool $navigate = false)
 */
#[Layout('components.layouts.login')]
#[Title('Sign In | TMS')]
class LoginForm extends Component
{
    #[Validate('required|email|max:255')]
    public string $email = '';

    #[Validate('required|min:6|max:255')]
    public string $password = '';

    public bool $hasInvalidError = false;

    public bool $showCountdown = false;

    public int $retryAfter = 0;

    public function mount(Request $request): void
    {
        if (Auth::check()) {
            $this->redirect(route('dashboard'), navigate: true);
            return;
        }

        $this->syncLockState($request);
    }

    public function syncLockState(Request $request): void
    {
        $email = $this->normalizedEmail();
        $lockUntil = $this->getActiveLockUntil($request, $email);
        $now = now()->timestamp;

        if ($lockUntil > $now) {
            $remaining = $lockUntil - $now;
            $this->hasInvalidError = true;
            $this->retryAfter = $remaining;
            $this->showCountdown = true;
            $this->addError('credentials', 'Invalid credentials!');
            $this->dispatch('start-error-countdown', seconds: $remaining);
        } else {
            $this->clearExpiredLock($request, $email);
        }
    }

    public function finishCountdown(Request $request): void
    {
        $email = $this->normalizedEmail();
        $lockUntil = $this->getActiveLockUntil($request, $email);
        $now = now()->timestamp;

        if ($lockUntil <= $now) {
            $this->clearExpiredLock($request, $email);
        } else {
            $remaining = $lockUntil - $now;
            $this->hasInvalidError = true;
            $this->showCountdown = true;
            $this->retryAfter = $remaining;
            $this->addError('credentials', 'Invalid credentials!');
            $this->dispatch('start-error-countdown', seconds: $remaining);
        }
    }

    public function login(Request $request): mixed
    {
        $email = $this->normalizedEmail();
        $lockUntil = $this->getActiveLockUntil($request, $email);
        $now = now()->timestamp;

        if ($lockUntil > $now) {
            $remaining = $lockUntil - $now;
            $this->hasInvalidError = true;
            $this->retryAfter = $remaining;
            $this->showCountdown = true;
            $this->addError('credentials', 'Invalid credentials!');
            $this->dispatch('start-error-countdown', seconds: $remaining);

            return null;
        }

        $this->resetErrorState();

        $this->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'min:6', 'max:255'],
        ], [
            'email.required' => 'Invalid credentials!',
            'email.email' => 'Invalid credentials!',
            'email.max' => 'Invalid credentials!',
            'password.required' => 'Invalid credentials!',
            'password.min' => 'Invalid credentials!',
            'password.max' => 'Invalid credentials!',
        ]);

        $throttleKey = $this->throttleKey($request, $email);
        $user = User::query()->where('email', $email)->first();

        $isAuthenticated = false;
        if ($user && (int) $user->status === 1) {
            $isAuthenticated = Auth::attempt([
                'email' => $email,
                'password' => $this->password,
                'status' => 1,
            ], false);
        }

        if ($isAuthenticated) {
            RateLimiter::clear($throttleKey);
            $this->clearAllLocks($request, $email);
            $request->session()->regenerate();

            return $this->redirect(route('dashboard'), navigate: true);
        }

        RateLimiter::hit($throttleKey, 120);
        $attempts = RateLimiter::attempts($throttleKey);

        $this->hasInvalidError = true;
        $this->addError('credentials', 'Invalid credentials!');

        if ($attempts >= 5) {
            $this->applyLock($request, $email, 60);
        } elseif ($attempts > 3) {
            $this->applyLock($request, $email, 10);
        } else {
            $this->retryAfter = 0;
            $this->showCountdown = false;
        }

        return null;
    }

    protected function normalizedEmail(): string
    {
        return Str::lower(trim($this->email));
    }

    protected function applyLock(Request $request, string $email, int $seconds): void
    {
        $until = now()->addSeconds($seconds)->timestamp;
        $expiresAt = now()->addSeconds($seconds + 10);

        Cache::put($this->accountLockKey($request, $email), $until, $expiresAt);
        Cache::put($this->lastAttemptLockKey($request), $until, $expiresAt);

        $this->retryAfter = $seconds;
        $this->showCountdown = true;
        $this->dispatch('start-error-countdown', seconds: $seconds);
    }

    protected function getActiveLockUntil(Request $request, string $email): int
    {
        $now = now()->timestamp;

        if ($email !== '') {
            $accountUntil = (int) Cache::get($this->accountLockKey($request, $email), 0);
            if ($accountUntil > $now) {
                return $accountUntil;
            }
        }

        $lastUntil = (int) Cache::get($this->lastAttemptLockKey($request), 0);
        return $lastUntil > $now ? $lastUntil : 0;
    }

    protected function clearExpiredLock(Request $request, string $email): void
    {
        $now = now()->timestamp;

        if ($email !== '' && (int) Cache::get($this->accountLockKey($request, $email), 0) <= $now) {
            Cache::forget($this->accountLockKey($request, $email));
        }

        if ((int) Cache::get($this->lastAttemptLockKey($request), 0) <= $now) {
            Cache::forget($this->lastAttemptLockKey($request));
        }

        $this->resetErrorState();
    }

    protected function clearAllLocks(Request $request, string $email): void
    {
        if ($email !== '') {
            Cache::forget($this->accountLockKey($request, $email));
        }
        Cache::forget($this->lastAttemptLockKey($request));

        $this->resetErrorState();
    }

    protected function resetErrorState(): void
    {
        $this->hasInvalidError = false;
        $this->showCountdown = false;
        $this->retryAfter = 0;
        $this->resetErrorBag('credentials');
    }

    protected function throttleKey(Request $request, string $email): string
    {
        return Str::transliterate('login_attempts|' . $email . '|' . $request->ip());
    }

    protected function accountLockKey(Request $request, string $email): string
    {
        return Str::transliterate('login_lock_acct|' . $email . '|' . $request->ip());
    }

    protected function lastAttemptLockKey(Request $request): string
    {
        return Str::transliterate('login_lock_last|' . $request->session()->getId() . '|' . $request->ip());
    }

    public function render(): mixed
    {
        return view('livewire.pages.auth.login-form');
    }
}
