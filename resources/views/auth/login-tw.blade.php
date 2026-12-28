@extends('layouts.app-tw')

@section('title', 'Login')

@section('session-messages', 'inline')

@section('content')
<div class="min-h-[70vh] flex items-center justify-center px-4">
    <div class="w-full max-w-md">
        <div class="bg-card rounded-lg border border-border shadow-sm p-8">
            <x-page-header title="Welcome Back" center>Sign in to your account</x-page-header>

            @include('partials.session-messages')

            {{-- a guest clicked Follow or "I'm going" (#2578): it happens once they're signed in --}}
            @if (!empty($pendingPrompt))
                <div class="mb-6 p-4 bg-primary/10 border border-primary/20 rounded-lg" data-pending-action>
                    <div class="flex items-start gap-3">
                        <i class="bi bi-star text-primary mt-0.5" aria-hidden="true"></i>
                        <div class="space-y-1">
                            <p class="font-medium text-foreground">{{ $pendingPrompt }}</p>
                            <p class="text-sm text-muted-foreground">
                                New here? <a href="{{ route('login.code') }}" class="text-primary hover:underline font-medium">Get a code by email</a> and it's done as soon as you type it in. No password needed.
                            </p>
                        </div>
                    </div>
                </div>
            @endif

            @if (session('sign_in_reason'))
                <div class="mb-6 p-4 bg-primary/10 border border-primary/20 rounded-lg">
                    <div class="flex items-center gap-3">
                        <i class="bi bi-info-circle text-primary"></i>
                        <span class="text-foreground">{{ session('sign_in_reason') }}</span>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ url('/login') }}" class="space-y-6">
                @csrf

                <x-ui.form-group name="email" label="Email Address" :error="$errors->first('email')">
                    <x-ui.input
                        type="email"
                        name="email"
                        id="email"
                        :value="old('email')"
                        placeholder="Enter your email address"
                        :hasError="$errors->has('email')"
                        autocomplete="email"
                        autofocus
                        required />
                </x-ui.form-group>

                <x-ui.form-group name="password" label="Password" :error="$errors->first('password')">
                    <x-ui.input
                        type="password"
                        name="password"
                        id="password"
                        placeholder="Enter your password"
                        :hasError="$errors->has('password')"
                        autocomplete="current-password"
                        required />
                </x-ui.form-group>

                <div class="flex items-center justify-between">
                    <label class="flex items-center gap-2 text-sm">
                        <x-ui.checkbox name="remember" :checked="(bool) (old('remember'))" />
                        <span class="text-muted-foreground">Remember me</span>
                    </label>
                    <a href="/password/reset" class="text-sm text-primary hover:underline">Forgot password?</a>
                </div>

                <x-ui.button type="submit" variant="default" class="w-full">
                    Sign In
                </x-ui.button>

                <x-ui.button :href="route('login.code')" variant="outline" class="w-full">
                    <i class="bi bi-envelope" aria-hidden="true"></i>
                    Email me a code instead
                </x-ui.button>

                <p class="text-center text-sm text-muted-foreground">
                    Don't have an account?
                    <a href="{{ url('/register') }}" class="text-primary hover:underline font-medium">Register</a>
                </p>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts.footer')
<script src="{{ asset('/js/csrf-refresh.js') }}?v={{ @filemtime(public_path('js/csrf-refresh.js')) }}"></script>
@endsection
