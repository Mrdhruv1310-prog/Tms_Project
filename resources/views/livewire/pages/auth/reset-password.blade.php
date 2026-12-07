<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.login')] class extends Component {
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public bool $submitted = false;

    public function resetPassword(): void
    {
        $this->submitted = true;

        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::where('email', $this->email)->first();

        if (!$user) {
            $this->addError('email', 'User not found.');
            return;
        }

        $user
            ->forceFill([
                'password' => Hash::make($this->password),
                'remember_token' => Str::random(60),
            ])
            ->save();

        Session::flash('successmessage', 'Password changed successfully.');

        $this->redirectRoute('login', navigate: true);
    }
};

?>

<div
    class="fixed inset-0 flex items-center justify-center bg-gradient-to-br from-[rgb(230,242,234)] via-[rgb(240,245,248)] to-[rgb(225,238,247)] p-3 xs:p-4 sm:p-6 lg:p-8 overflow-y-auto overflow-x-hidden">

    <!-- Decorative Glow Elements for Professional Depth -->
    <div
        class="absolute -top-32 -left-32 w-72 h-72 sm:w-96 sm:h-96 bg-[rgb(114,204,74)]/15 rounded-full blur-3xl pointer-events-none transform-gpu">
    </div>
    <div
        class="absolute -bottom-32 -right-32 w-72 h-72 sm:w-96 sm:h-96 bg-[rgb(7,139,221)]/15 rounded-full blur-3xl pointer-events-none transform-gpu">
    </div>

    <!-- White Solid Card -->
    <div
        class="relative w-full max-w-[320px] xs:max-w-xs sm:max-w-sm md:max-w-md lg:max-w-md space-y-3.5 sm:space-y-4 rounded-2xl sm:rounded-3xl bg-white p-5 xs:p-6 sm:p-8 md:p-10 shadow-[0_20px_50px_rgba(0,0,0,0.08)] my-auto border border-gray-100 mx-auto">

        <!-- Logo & Header -->
        <div class="flex flex-col items-center text-center">
            <div class="flex px-3 py-2 sm:px-5 sm:py-2.5 items-center justify-center rounded-2xl">
                <img class="h-8 sm:h-10 w-auto object-contain drop-shadow-xs" src="{{ url('icons/tms.png') }}"
                    alt="Your Company">
            </div>

            <h2 class="mt-2 sm:mt-3 text-lg sm:text-2xl font-bold tracking-tight text-gray-900">
                Reset Your Password
            </h2>

            <p class="mt-1 text-xs sm:text-sm text-gray-500 max-w-[260px] sm:max-w-none">
                Enter your email and create a new password.
            </p>
        </div>

        <!-- Form -->
        <form wire:submit.prevent="resetPassword" class="mt-4 sm:mt-6 space-y-3.5 sm:space-y-4" novalidate>

            <!-- EMAIL -->
            <div>
                <x-input-label for="email" :value="__('Email address')"
                    class="block text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-gray-600 mb-1" />

                <div class="relative">
                    <input wire:model.defer="email" id="email"
                        class="block w-full rounded-xl border border-gray-200 bg-gray-50/50 px-3.5 sm:px-4 py-2 sm:py-2.5 text-gray-800 text-xs sm:text-sm shadow-xs placeholder:text-gray-400 focus:outline-hidden focus:ring-2 transition-all duration-150
                            @if ($submitted && $errors->has('email')) border-red-300 text-red-900 placeholder-red-300 focus:border-red-500 focus:ring-red-200
                            @else focus:border-[rgb(7,139,221)] focus:bg-white focus:ring-[rgb(7,139,221)]/15 @endif"
                        type="email" name="email" autocomplete="email" placeholder="name@example.com" />

                    @if ($submitted)
                        <x-input-error :messages="$errors->get('email')" class="mt-1 text-xs" />
                    @endif
                </div>
            </div>

            <!-- PASSWORD -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <x-input-label for="password" :value="__('New Password')"
                        class="block text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-gray-600" />
                </div>
                <div class="flex flex-col" x-data="{ show: false }">
                    <div class="relative">
                        <input wire:model.defer="password" id="password"
                            class="block w-full rounded-xl border border-gray-200 bg-gray-50/50 px-3.5 sm:px-4 py-2 sm:py-2.5 pr-11 text-gray-800 text-xs sm:text-sm shadow-xs placeholder:text-gray-400 focus:outline-hidden focus:ring-2 transition-all duration-150
                            @if ($submitted && $errors->has('password')) border-red-300 text-red-900 placeholder-red-300 focus:border-red-500 focus:ring-red-200
                            @else focus:border-[rgb(7,139,221)] focus:bg-white focus:ring-[rgb(7,139,221)]/15 @endif"
                            :type="show ? 'text' : 'password'" name="password" autocomplete="new-password"
                            placeholder="••••••••" />

                        <button type="button"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-400 hover:text-[rgb(7,139,221)] focus:outline-hidden transition-colors duration-150 cursor-pointer min-h-[40px] min-w-[40px] justify-center"
                            @click="show = !show" aria-label="Toggle password visibility">
                            <svg x-cloak x-show="!show" xmlns="http://www.w3.org/2000/svg" fill="none"
                                viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <svg x-cloak x-show="show" xmlns="http://www.w3.org/2000/svg" fill="none"
                                viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                        </button>
                    </div>
                    @if ($submitted)
                        <x-input-error :messages="$errors->get('password')" class="mt-1 text-xs" />
                    @endif
                </div>
            </div>

            <!-- CONFIRM PASSWORD -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <x-input-label for="password_confirmation" :value="__('Confirm Password')"
                        class="block text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-gray-600" />
                </div>
                <div class="flex flex-col" x-data="{ show: false }">
                    <div class="relative">
                        <input wire:model.defer="password_confirmation" id="password_confirmation"
                            class="block w-full rounded-xl border border-gray-200 bg-gray-50/50 px-3.5 sm:px-4 py-2 sm:py-2.5 pr-11 text-gray-800 text-xs sm:text-sm shadow-xs placeholder:text-gray-400 focus:outline-hidden focus:ring-2 transition-all duration-150
                            @if ($submitted && $errors->has('password_confirmation')) border-red-300 text-red-900 placeholder-red-300 focus:border-red-500 focus:ring-red-200
                            @else focus:border-[rgb(7,139,221)] focus:bg-white focus:ring-[rgb(7,139,221)]/15 @endif"
                            :type="show ? 'text' : 'password'" name="password_confirmation" autocomplete="new-password"
                            placeholder="••••••••" />

                        <button type="button"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-400 hover:text-[rgb(7,139,221)] focus:outline-hidden transition-colors duration-150 cursor-pointer min-h-[40px] min-w-[40px] justify-center"
                            @click="show = !show" aria-label="Toggle confirm password visibility">
                            <svg x-cloak x-show="!show" xmlns="http://www.w3.org/2000/svg" fill="none"
                                viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <svg x-cloak x-show="show" xmlns="http://www.w3.org/2000/svg" fill="none"
                                viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                        </button>
                    </div>
                    @if ($submitted)
                        <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1 text-xs" />
                    @endif
                </div>
            </div>

            <!-- RESET BUTTON -->
            <div class="pt-1">
                <button type="submit" wire:loading.attr="disabled"
                    class="flex w-full justify-center items-center rounded-xl bg-[rgb(7,139,221)] px-4 py-2.5 sm:py-3 text-xs sm:text-sm font-semibold text-white shadow-md shadow-[rgb(7,139,221)]/20 hover:opacity-95 active:scale-[0.99] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[rgb(7,139,221)] transition-all duration-150 transform-gpu min-h-[42px] cursor-pointer">
                    {{ __('Reset Password') }}
                </button>
            </div>

        </form>
    </div>
</div>
