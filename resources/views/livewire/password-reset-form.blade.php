<div class="flex min-h-full flex-col justify-center px-6 py-12 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-sm">
        <img class="mx-auto h-10 w-auto" src="{{ asset('icons/tms.png') }}" alt="NS Group">
        <h2 class="mt-6 text-center text-2xl font-bold leading-9 tracking-tight text-gray-900">
            Reset your password
        </h2>
        <p class="mt-1 text-center text-xs sm:text-sm text-gray-500">
            Resetting password for <strong class="font-semibold text-gray-800">{{ $email }}</strong>
        </p>
    </div>

    <div class="mt-8 sm:mx-auto sm:w-full sm:max-w-sm" x-data="{ showPassword: false, showConfirm: false, password: '', password_confirmation: '' }">
        <form wire:submit="resetPassword" class="space-y-5" novalidate>
            <!-- Default Email Address from Reset Link -->
            <div>
                <x-input-label for="email" :value="__('Email address')"
                    class="block text-sm font-medium leading-6 text-gray-900" />
                <div class="mt-1.5">
                    <input wire:model="email" id="email" type="email" name="email" value="{{ $email }}"
                        readonly aria-readonly="true"
                        class="block w-full rounded-md border-gray-300 bg-gray-100 text-gray-700 shadow-sm sm:text-sm cursor-not-allowed focus:border-gray-300 focus:ring-0" />
                    <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
                </div>
            </div>

            <!-- New Password -->
            <div>
                <x-input-label for="password" :value="__('New Password')"
                    class="block text-sm font-medium leading-6 text-gray-900" />
                <div class="mt-1.5 relative">
                    <input wire:model="password" x-model="password" id="password" name="password"
                        :type="showPassword ? 'text' : 'password'" autocomplete="new-password" placeholder="••••••••"
                        class="w-full rounded-md border-gray-300 shadow-sm pr-10 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                    <button type="button" @click="showPassword = !showPassword"
                        aria-label="Toggle new password visibility"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-500 hover:text-gray-700 cursor-pointer">
                        <svg x-show="!showPassword" class="w-5 h-5" fill="none" stroke="currentColor"
                            stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <svg x-cloak x-show="showPassword" class="w-5 h-5" fill="none" stroke="currentColor"
                            stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </button>
                </div>
                <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
            </div>

            <!-- Confirm Password -->
            <div>
                <x-input-label for="password_confirmation" :value="__('Confirm Password')"
                    class="block text-sm font-medium leading-6 text-gray-900" />
                <div class="mt-1.5 relative">
                    <input wire:model="password_confirmation" x-model="password_confirmation" id="password_confirmation"
                        name="password_confirmation" :type="showConfirm ? 'text' : 'password'"
                        autocomplete="new-password" placeholder="••••••••"
                        class="w-full rounded-md border-gray-300 shadow-sm pr-10 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                    <button type="button" @click="showConfirm = !showConfirm"
                        aria-label="Toggle confirm password visibility"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-500 hover:text-gray-700 cursor-pointer">
                        <svg x-show="!showConfirm" class="w-5 h-5" fill="none" stroke="currentColor"
                            stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <svg x-cloak x-show="showConfirm" class="w-5 h-5" fill="none" stroke="currentColor"
                            stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </button>
                </div>
                <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1.5" />
            </div>

            <!-- Password Strength Checklist -->
            <ul class="space-y-1.5 text-sm">
                <li class="flex items-center">
                    <span
                        :class="password === password_confirmation && password.length > 0 ? 'bg-green-100 text-green-700' :
                            'bg-red-100 text-red-700'"
                        class="rounded-full p-1 text-xs font-bold">
                        <span x-show="password === password_confirmation && password.length > 0">✓</span>
                        <span x-show="password !== password_confirmation || password.length === 0">✕</span>
                    </span>
                    <span
                        :class="password === password_confirmation && password.length > 0 ? 'text-green-700' : 'text-red-700'"
                        class="ml-2.5 font-medium"
                        x-text="password === password_confirmation && password.length > 0 ? 'Passwords match' : 'Passwords do not match'"></span>
                </li>

                <li class="flex items-center">
                    <span :class="password.length >= 8 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
                        class="rounded-full p-1 text-xs font-bold">
                        <span x-show="password.length >= 8">✓</span>
                        <span x-show="password.length < 8">✕</span>
                    </span>
                    <span :class="password.length >= 8 ? 'text-green-700' : 'text-red-700'" class="ml-2.5 font-medium"
                        x-text="password.length >= 8 ? 'At least 8 characters reached' : 'At least 8 characters required'"></span>
                </li>

                <li class="flex items-center">
                    <span :class="/[A-Z]/.test(password) ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
                        class="rounded-full p-1 text-xs font-bold">
                        <span x-show="/[A-Z]/.test(password)">✓</span>
                        <span x-show="!/[A-Z]/.test(password)">✕</span>
                    </span>
                    <span :class="/[A-Z]/.test(password) ? 'text-green-700' : 'text-red-700'"
                        class="ml-2.5 font-medium">At least one uppercase letter (A–Z)</span>
                </li>

                <li class="flex items-center">
                    <span :class="/[a-z]/.test(password) ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
                        class="rounded-full p-1 text-xs font-bold">
                        <span x-show="/[a-z]/.test(password)">✓</span>
                        <span x-show="!/[a-z]/.test(password)">✕</span>
                    </span>
                    <span :class="/[a-z]/.test(password) ? 'text-green-700' : 'text-red-700'"
                        class="ml-2.5 font-medium">At least one lowercase letter (a–z)</span>
                </li>

                <li class="flex items-center">
                    <span
                        :class="/[!@#$%^&*()_+\-=\[\]{}|\\:;,.<>\/?~]/.test(password) ? 'bg-green-100 text-green-700' :
                            'bg-red-100 text-red-700'"
                        class="rounded-full p-1 text-xs font-bold">
                        <span x-show="/[!@#$%^&*()_+\-=\[\]{}|\\:;,.<>\/?~]/.test(password)">✓</span>
                        <span x-show="!/[!@#$%^&*()_+\-=\[\]{}|\\:;,.<>\/?~]/.test(password)">✕</span>
                    </span>
                    <span
                        :class="/[!@#$%^&*()_+\-=\[\]{}|\\:;,.<>\/?~]/.test(password) ? 'text-green-700' : 'text-red-700'"
                        class="ml-2.5 font-medium">At least one special character</span>
                </li>
            </ul>

            <div>
                <button type="submit" wire:loading.attr="disabled"
                    class="flex w-full justify-center items-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50 cursor-pointer">
                    <span wire:loading.remove>{{ __('Reset Password') }}</span>
                    <span wire:loading>{{ __('Resetting...') }}</span>
                </button>
            </div>
        </form>
    </div>
</div>
