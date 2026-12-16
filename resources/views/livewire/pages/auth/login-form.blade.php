<div x-cloak x-data="{
    hasError: @entangle('hasInvalidError'),
    secondsLeft: @entangle('retryAfter'),
    countdownActive: @entangle('showCountdown'),
    timer: null,
    get isLocked() {
        return this.countdownActive && this.secondsLeft > 0;
    },
    startTimer(sec) {
        clearInterval(this.timer);
        const parsed = Number(sec) || 0;
        if (parsed <= 0) {
            this.secondsLeft = 0;
            this.countdownActive = false;
            this.hasError = false;
            return;
        }
        this.secondsLeft = parsed;
        this.countdownActive = true;
        this.hasError = true;
        this.timer = setInterval(() => {
            if (this.secondsLeft > 1) {
                this.secondsLeft--;
            } else {
                this.secondsLeft = 0;
                this.countdownActive = false;
                clearInterval(this.timer);
                $wire.finishCountdown();
            }
        }, 1000);
    }
}" x-init="if (countdownActive && secondsLeft > 0) { startTimer(secondsLeft); }" @start-error-countdown.window="startTimer($event.detail.seconds)"
    class="fixed inset-0 flex items-center justify-center bg-gradient-to-br from-[rgb(230,242,234)] via-[rgb(240,245,248)] to-[rgb(225,238,247)] p-3 xs:p-4 sm:p-6 lg:p-8 overflow-y-auto overflow-x-hidden">

    <!-- Decorative Glow Elements (Optimized for fast rendering and scaling) -->
    <div
        class="absolute -top-32 -left-32 w-72 h-72 sm:w-80 sm:h-80 bg-[rgb(114,204,74)]/15 rounded-full blur-2xl pointer-events-none transform-gpu">
    </div>
    <div
        class="absolute -bottom-32 -right-32 w-72 h-72 sm:w-80 sm:h-80 bg-[rgb(7,139,221)]/15 rounded-full blur-2xl pointer-events-none transform-gpu">
    </div>

    <div
        class="relative w-full max-w-[320px] xs:max-w-xs sm:max-w-sm md:max-w-md lg:max-w-md space-y-5 sm:space-y-6 rounded-2xl sm:rounded-3xl bg-white/90 backdrop-blur-md p-5 xs:p-6 sm:p-8 md:p-10 shadow-[0_15px_40px_rgba(0,0,0,0.06)] my-auto border border-white/80 ring-1 ring-black/5 mx-auto">

        <!-- Logo & Header -->
        <div class="flex flex-col items-center text-center">
            <div class="flex px-3 py-2 sm:px-5 sm:py-2.5 items-center justify-center rounded-2xl">
                <img class="h-9 sm:h-11 w-auto object-contain drop-shadow-xs" src="{{ url('icons/tms.png') }}"
                    alt="Your Company">
            </div>

            <h2 class="mt-3 sm:mt-4 text-xl sm:text-2xl font-bold tracking-tight text-gray-900">
                Welcome Back
            </h2>

            <p class="mt-1 text-xs sm:text-sm text-gray-500 max-w-[260px] sm:max-w-none">
                Please enter your credentials to access your account.
            </p>
        </div>

        <form wire:submit="login" class="mt-4 sm:mt-6 space-y-3.5 sm:space-y-4" novalidate>

            <!-- Email Address -->
            <div>
                <x-input-label for="email" :value="__('Email address')"
                    class="block text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-gray-600 mb-1" />

                <div class="relative">
                    <input wire:model="email" id="email"
                        x-bind:disabled="isLocked"
                        x-bind:readonly="isLocked"
                        @keydown="if (isLocked) $event.preventDefault()"
                        @paste="if (isLocked) $event.preventDefault()"
                        :class="(hasError || isLocked)
                            ? 'border-red-300 text-red-900 placeholder-red-300 focus:border-red-500 focus:ring-red-200'
                            : 'focus:border-[rgb(7,139,221)] focus:bg-white focus:ring-[rgb(7,139,221)]/15'"
                        class="block w-full rounded-xl border border-gray-200/80 bg-gray-50/50 px-3.5 sm:px-4 py-2 sm:py-2.5 text-gray-800 text-xs sm:text-sm shadow-xs placeholder:text-gray-400 focus:outline-hidden focus:ring-2 transition-all duration-150 disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed"
                        type="email" name="email" autofocus autocomplete="username" placeholder="name@example.com" />

                    <x-input-error :messages="$errors->get('email')" class="mt-1 text-xs" />
                </div>
            </div>

            <!-- Password -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <x-input-label for="password" :value="__('Password')"
                        class="block text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-gray-600" />

                    @if (Route::has('forget.password'))
                        <div class="text-xs sm:text-sm">
                            <a href="{{ route('forget.password') }}" wire:navigate
                                class="font-medium text-[rgb(7,139,221)] hover:text-[rgb(7,139,221)]/80 transition-colors duration-150 py-1 inline-block">
                                Forgot password?
                            </a>
                        </div>
                    @endif
                </div>

                <div class="flex flex-col" x-data="{ show: false }">
                    <div class="relative">
                        <input wire:model="password" id="password"
                            x-bind:disabled="isLocked"
                            x-bind:readonly="isLocked"
                            @keydown="if (isLocked) $event.preventDefault()"
                            @paste="if (isLocked) $event.preventDefault()"
                            :class="(hasError || isLocked)
                                ? 'border-red-300 text-red-900 placeholder-red-300 focus:border-red-500 focus:ring-red-200'
                                : 'focus:border-[rgb(7,139,221)] focus:bg-white focus:ring-[rgb(7,139,221)]/15'"
                            class="block w-full rounded-xl border border-gray-200/80 bg-gray-50/50 px-3.5 sm:px-4 py-2 sm:py-2.5 pr-11 text-gray-800 text-xs sm:text-sm shadow-xs placeholder:text-gray-400 focus:outline-hidden focus:ring-2 transition-all duration-150 disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed"
                            :type="show ? 'text' : 'password'" name="password" autocomplete="current-password"
                            placeholder="••••••••" />

                        <button type="button"
                            x-bind:disabled="isLocked"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-400 hover:text-[rgb(7,139,221)] focus:outline-hidden transition-colors duration-150 cursor-pointer min-h-[44px] min-w-[44px] justify-center disabled:opacity-50 disabled:cursor-not-allowed"
                            @click="show = !show" aria-label="Toggle password visibility">

                            <svg x-cloak x-show="!show" xmlns="http://www.w3.org/2000/svg" fill="none"
                                viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>

                            <svg x-cloak x-show="show" xmlns="http://www.w3.org/2000/svg" fill="none"
                                viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                        </button>
                    </div>

                    <x-input-error :messages="$errors->get('password')" class="mt-1 text-xs" />

                    <!-- Stays visible until secondsLeft hits 0; automatically removes when lock finishes -->
                    <div x-cloak x-show="hasError || isLocked"
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0"
                        x-transition:enter-end="opacity-100"
                        x-transition:leave="transition ease-in duration-300"
                        x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0"
                        class="mt-2 rounded-xl bg-red-50 p-2.5 text-xs text-red-700 border border-red-100 shadow-2xs">
                        <span>Invalid credentials!</span>
                        <span x-show="isLocked">
                            Please wait <strong x-text="secondsLeft"></strong>s.
                        </span>
                    </div>
                </div>
            </div>

            <!-- Sign In Button -->
            <div class="pt-2" x-data="{ clicked: false }">
                <button type="submit"
                    x-bind:disabled="isLocked"
                    wire:loading.attr="disabled"
                    @click="clicked = true; setTimeout(() => clicked = false, 300)"
                    :class="clicked ? 'ring-2 ring-[rgb(7,139,221)]/40 scale-[0.98]' :
                        'hover:opacity-95 shadow-[rgb(7,139,221)]/20'"
                    class="flex w-full justify-center items-center rounded-xl bg-[rgb(7,139,221)] px-4 py-2.5 text-xs sm:text-sm font-semibold text-white shadow-md active:scale-[0.99] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[rgb(7,139,221)] transition-all duration-150 transform-gpu min-h-[44px] cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <span wire:loading.remove>{{ __('Sign in') }}</span>
                    <span wire:loading class="inline-flex items-center gap-2">
                        {{ __('Signing in...') }}
                        <svg class="inline-block animate-spin h-4 w-4 text-white" viewBox="0 0 24 24">
                            <path fill="currentColor"
                                d="M12,1A11,11,0,1,0,23,12,11,11,0,0,0,12,1Zm0,19a8,8,0,1,1,8-8A8,8,0,0,1,12,20Z"
                                opacity="0.25" />
                            <path fill="currentColor"
                                d="M12,4a8,8,0,0,1,7.89,6.7A1.53,1.53,0,0,0,21.38,12h0a1.5,1.5,0,0,0,1.48-1.75,11,11,0,0,0-21.72,0A1.5,1.5,0,0,0,2.62,12h0a1.53,1.53,0,0,0,1.49-1.3A8,8,0,0,1,12,4Z" />
                        </svg>
                    </span>
                </button>
            </div>
        </form>

        <!-- Session Notifications -->
        @if (session()->has('errormessage'))
            <div x-init="$dispatch('notify', { message: '{{ session('errormessage') }}', type: 'error' })"></div>
        @endif

        @if (session()->has('successmessage'))
            <div x-init="$dispatch('notify', { message: '{{ session('successmessage') }}', type: 'success' })"></div>
        @endif
    </div>
</div>
