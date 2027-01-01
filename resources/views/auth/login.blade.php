@extends('layouts.guest')

@section('content')
<div class="min-h-dvh auth-page flex items-start justify-center px-4 py-6 sm:px-6 sm:py-10 lg:px-8">
    <div class="w-full max-w-md space-y-6 sm:space-y-8">
        <!-- Logo and Title -->
        @include('partials.auth-header', ['subtitle' => 'Sign in to your account'])

        <!-- Login Card -->
        <div class="auth-card rounded-xl shadow-xl overflow-hidden">
            <div
                x-data="loginMode"
                x-on:use-password-login.stop="usePassword()"
                data-prefers-password="{{ $errors->any() ? '1' : '0' }}"
                class="auth-card-body"
            >
                @include('partials.auth-errors', ['heading' => 'There were some errors with your submission:'])

                <div x-show="!showPassword" x-cloak>
                    @include('partials.passkey-authenticate', [
                        'autoPromptPasskey' => ! $errors->any() && ! session()->has('authenticatePasskey::message'),
                    ])

                    <button
                        type="button"
                        x-show="supported"
                        @click="usePassword()"
                        class="mt-4 inline-flex items-center text-sm font-medium text-primary-600 transition hover:text-primary-500 dark:text-primary-400"
                    >
                        Sign in with password instead
                        <i class="fas fa-arrow-right ml-2"></i>
                    </button>
                </div>

                <div x-show="showPassword" x-cloak>
                    <button
                        type="button"
                        x-show="supported"
                        @click="usePasskey()"
                        class="mb-4 inline-flex items-center text-sm font-medium text-primary-600 transition hover:text-primary-500 dark:text-primary-400"
                    >
                        <i class="fas fa-arrow-left mr-2"></i>
                        Sign in with passkey
                    </button>

                    <!-- Login Form -->
                    <form method="POST" action="{{ route('login') }}" class="space-y-6">
                        @csrf

                        <!-- Username/Email Field -->
                        <div>
                            <x-label for="username" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                Username or Email
                            </x-label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-user text-gray-400"></i>
                                </div>
                                <x-input
                                    id="username"
                                    type="text"
                                    name="username"
                                    value="{{ old('username') }}"
                                    required
                                    autofocus
                                    class="block w-full auth-field-leading pr-3 py-3 border border-gray-300 dark:border-gray-600 dark:bg-(--surface-card-dark) dark:text-white dark:placeholder-gray-400 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition @error('username') border-red-500 @enderror"
                                    placeholder="Enter your username or email" />
                            </div>
                            @error('username')
                                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Password Field -->
                        <div>
                            <x-label for="password" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                Password
                            </x-label>
                            <div class="relative" x-data="passwordToggle">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-lock text-gray-400"></i>
                                </div>
                                <x-input
                                    id="password"
                                    type="password"
                                    x-ref="field"
                                    name="password"
                                    required
                                    class="block w-full auth-field-leading auth-field-trailing py-3 border border-gray-300 dark:border-gray-600 dark:bg-(--surface-card-dark) dark:text-white dark:placeholder-gray-400 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition @error('password') border-red-500 @enderror"
                                    placeholder="Enter your password" />
                                <button type="button" class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200" @click="toggle">
                                    <i class="fas" :class="iconClass()"></i>
                                </button>
                            </div>
                            @error('password')
                                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Remember Me -->
                        <div class="flex items-center justify-between">
                            <div class="flex items-center">
                                <input
                                    id="rememberme"
                                    name="rememberme"
                                    type="checkbox"
                                    @checked(old('rememberme'))
                                    class="h-4 w-4 text-primary-600 dark:text-primary-400 focus:ring-primary-500 border-gray-300 dark:border-gray-600 rounded"
                                >
                                <x-label for="rememberme" class="ml-2 block text-sm text-gray-700 dark:text-gray-300">
                                    Remember me
                                </x-label>
                            </div>

                            @if(Route::has('forgottenpassword'))
                                <a href="{{ route('forgottenpassword') }}" class="text-sm font-medium text-primary-600 dark:text-primary-400 hover:text-primary-500 transition">
                                    Forgot password?
                                </a>
                            @endif
                        </div>

                        <!-- CAPTCHA (reCAPTCHA or Turnstile) -->
                        @include('partials.auth-captcha')

                        <!-- Submit Button -->
                        <div>
                            <x-button
                                type="submit"
                                class="w-full"
                                icon="fas fa-sign-in-alt"
                            >
                                Sign In
                            </x-button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Card Footer -->
            <div class="border-t border-gray-200 surface-panel-alt px-5 py-4 dark:border-gray-700 sm:px-8">
                <div class="flex flex-col sm:flex-row justify-between items-center gap-3 text-sm">
                    <div class="flex flex-col sm:flex-row gap-3 items-center">
                        @if(Route::has('register'))
                            <a href="{{ route('register') }}" class="text-primary-600 dark:text-primary-400 hover:text-primary-500 font-medium transition">
                                <i class="fas fa-user-plus mr-1"></i> Create an account
                            </a>
                        @endif

                        @if(Route::has('contact-us'))
                            <a href="{{ route('contact-us') }}" class="text-primary-600 dark:text-primary-400 hover:text-primary-500 font-medium transition">
                                <i class="fas fa-envelope mr-1"></i> Contact Us
                            </a>
                        @endif
                    </div>

                    <a href="{{ url('/') }}" class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 transition">
                        <i class="fas fa-home mr-1"></i> Back to home
                    </a>
                </div>
            </div>
        </div>

        <!-- Additional Info -->
        @include('partials.auth-copyright')
    </div>
</div>

@endsection
