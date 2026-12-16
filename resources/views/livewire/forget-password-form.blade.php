<div x-data="{
    secondsLeft: @entangle('retryAfter'),
    locked: @entangle('isRateLimited'),
    timer: null,
    get isLocked() {
        return this.locked && this.secondsLeft > 0;
    },
    startTimer(sec) {
        clearInterval(this.timer);
        const parsed = Number(sec) || 0;
        if (parsed <= 0) {
            this.secondsLeft = 0;
            this.locked = false;
            return;
        }
        this.secondsLeft = parsed;
        this.locked = true;
        this.timer = setInterval(() => {
            if (this.secondsLeft > 1) {
                this.secondsLeft--;
            } else {
                this.secondsLeft = 0;
                this.locked = false;
                clearInterval(this.timer);
                $wire.finishCountdown();
            }
        }, 1000);
    }
}" x-init="if (locked && secondsLeft > 0) { startTimer(secondsLeft); }" @start-forgot-countdown.window="startTimer($event.detail.seconds)"
    class="fixed inset-0 flex items-center justify-center bg-gradient-to-br from-[rgb(230,242,234)] via-[rgb(240,245,248)] to-[rgb(225,238,247)] p-3 sm:p-6 lg:p-8 overflow-y-auto antialiased">
    <div
        class="absolute -top-32 -left-32 w-72 sm:w-96 h-72 sm:h-96 bg-[rgb(114,204,74)]/15 rounded-full blur-3xl pointer-events-none">
    </div>
    <div
        class="absolute -bottom-32 -right-32 w-72 sm:w-96 h-72 sm:h-96 bg-[rgb(7,139,221)]/15 rounded-full blur-3xl pointer-events-none">
    </div>

    <div
        class="relative w-full max-w-md space-y-5 sm:space-y-6 rounded-2xl sm:rounded-3xl bg-white/90 backdrop-blur-xl p-5 sm:p-8 shadow-[0_20px_50px_rgba(0,0,0,0.08)] my-auto border border-white/80 ring-1 ring-black/5">
        <div class="flex flex-col items-center text-center">
            <div class="flex px-3 py-2 items-center justify-center rounded-2xl">
                <img class="h-10 sm:h-12 w-auto object-contain" src="{{ asset('icons/tms.png') }}" alt="NS Group">
            </div>

            <h2 class="mt-3 text-xl sm:text-2xl font-bold tracking-tight text-gray-900">
                Forgot password
            </h2>

            <p class="mt-1 text-xs sm:text-sm text-gray-500">
                Enter your email address to reset your password.
            </p>
        </div>

        <form wire:submit="forgotPassword" class="mt-4 space-y-4" novalidate>
            <div>
                <x-input-label for="email" :value="__('Email address')"
                    class="block text-xs font-semibold uppercase tracking-wider text-gray-600 mb-1.5" />

                <input wire:model="email" id="email" type="email" name="email" autocomplete="email"
                    placeholder="name@example.com" x-bind:disabled="isLocked" x-bind:readonly="isLocked"
                    @keydown="if (isLocked) $event.preventDefault()" @paste="if (isLocked) $event.preventDefault()"
                    class="block w-full rounded-xl border border-gray-200 bg-gray-50/50 px-3.5 py-2.5 text-sm text-gray-800 placeholder:text-gray-400 focus:outline-none focus:ring-2 transition-all duration-150 disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed
                        @if ($submitted && $errors->has('email')) border-red-300 text-red-900 placeholder-red-300 focus:border-red-500 focus:ring-red-200
                        @else focus:border-[rgb(7,139,221)] focus:bg-white focus:ring-[rgb(7,139,221)]/15 @endif" />

                @if ($submitted)
                    <x-input-error :messages="$errors->get('email')" class="mt-1.5 text-xs" />
                @endif

                <div x-cloak x-show="isLocked" class="mt-1.5 text-xs text-red-600">
                    Too many requests. Please wait <strong x-text="secondsLeft"></strong>s.
                </div>
            </div>

            <div class="pt-2">
                <button type="submit" x-bind:disabled="isLocked" wire:loading.attr="disabled"
                    class="flex w-full justify-center items-center rounded-xl bg-[rgb(7,139,221)] px-4 py-3 text-sm font-semibold text-white shadow-md shadow-[rgb(7,139,221)]/20 hover:opacity-95 active:scale-[0.99] transition-all duration-150 min-h-[44px] cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <span wire:loading.remove>{{ __('Send Reset Link') }}</span>
                    <span wire:loading>{{ __('Sending...') }}</span>
                </button>
            </div>
        </form>

        <div class="text-center text-sm pt-2">
            <a href="{{ route('login') }}" wire:navigate
                class="inline-flex items-center font-medium text-[rgb(7,139,221)] hover:text-[rgb(7,139,221)]/80 transition-colors">
                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                Back to Login
            </a>
        </div>
    </div>

    @if (session()->has('errormessage'))
        <div x-init="$dispatch('notify', { message: '{{ session('errormessage') }}', type: 'error' })"></div>
    @endif
    @if (session()->has('successmessage'))
        <div x-init="$dispatch('notify', { message: '{{ session('successmessage') }}', type: 'success' })"></div>
    @endif
</div>
