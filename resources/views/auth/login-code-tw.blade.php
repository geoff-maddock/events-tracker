@extends('layouts.app-tw')

@section('title', 'Sign in with a code')

@section('session-messages', 'inline')

@section('content')
<div class="min-h-[70vh] flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md">
        <div class="bg-card rounded-lg border border-border shadow-sm p-5 sm:p-8">
            @if ($sentTo)
                <x-page-header title="Check Your Email" center>
                    We sent a 6-digit code to <span class="font-medium text-foreground break-all">{{ $sentTo }}</span>
                </x-page-header>
            @else
                <x-page-header title="Sign In With a Code" center>We'll email you a 6-digit code. No password needed, and if you're new it creates your account.</x-page-header>
            @endif

            {{-- a guest clicked Follow or "I'm going" (#2578): it happens as soon as the code is right --}}
            @if (!empty($pendingPrompt))
                <div class="mb-6 p-4 bg-primary/10 border border-primary/20 rounded-lg" data-pending-action>
                    <div class="flex items-start gap-3">
                        <i class="bi bi-star text-primary mt-0.5" aria-hidden="true"></i>
                        <p class="font-medium text-foreground">{{ $pendingPrompt }}</p>
                    </div>
                </div>
            @endif

            @include('partials.session-messages')

            @if ($sentTo)
                <form method="POST" action="{{ route('login.code.verify') }}" class="space-y-6">
                    @csrf

                    <x-ui.form-group name="code" label="Code" :error="$errors->first('code')">
                        <x-ui.input
                            type="text"
                            name="code"
                            id="code"
                            placeholder="123456"
                            :hasError="$errors->has('code')"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            class="text-center tracking-widest"
                            autofocus
                            required />
                    </x-ui.form-group>

                    <label class="flex items-center gap-2 text-sm">
                        <x-ui.checkbox name="remember" value="1" checked />
                        <span class="text-muted-foreground">Keep me signed in on this device</span>
                    </label>

                    <x-ui.button type="submit" class="w-full">Sign In</x-ui.button>
                </form>

                <div class="mt-6 space-y-3 text-center text-sm text-muted-foreground">
                    <p>The code works for {{ config('signup.codes.minutes') }} minutes. No email yet? Check your spam folder.</p>
                    <div class="flex flex-wrap justify-center gap-x-4 gap-y-2">
                        <form method="POST" action="{{ route('login.code.resend') }}">
                            @csrf
                            <button type="submit" class="text-primary hover:underline font-medium">Send a new code</button>
                        </form>
                        <form method="POST" action="{{ route('login.code.restart') }}">
                            @csrf
                            <button type="submit" class="text-primary hover:underline font-medium">Use another address</button>
                        </form>
                    </div>
                </div>
            @else
                <form method="POST" action="{{ route('login.code.send') }}" class="space-y-6">
                    @csrf

                    {{-- honeypot (#2312): moved off-screen rather than display:none, which some bots skip --}}
                    <div aria-hidden="true" style="position:absolute; left:-10000px; width:1px; height:1px; overflow:hidden;">
                        <label for="{{ \App\Services\Signup\SignupFormToken::HONEYPOT }}">Leave this field empty</label>
                        <input type="text" name="{{ \App\Services\Signup\SignupFormToken::HONEYPOT }}" id="{{ \App\Services\Signup\SignupFormToken::HONEYPOT }}" value="" tabindex="-1" autocomplete="off">
                    </div>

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

                    {{-- the widget is a fixed 304px: scaled down where the card has less room than that --}}
                    <div class="flex justify-center max-[410px]:scale-[0.85] max-[362px]:scale-[0.7]">
                        {!! NoCaptcha::display() !!}
                    </div>

                    <x-ui.button type="submit" class="w-full">Email Me a Code</x-ui.button>
                </form>
            @endif

            <p class="mt-6 text-center text-sm text-muted-foreground">
                <a href="{{ route('login') }}" class="text-primary hover:underline font-medium">Sign in with a password</a>
            </p>
        </div>
    </div>
</div>
@endsection

@section('scripts.footer')
{{-- they leave for their mail app and come back: refresh a stale CSRF token --}}
<script src="{{ asset('/js/csrf-refresh.js') }}?v={{ @filemtime(public_path('js/csrf-refresh.js')) }}"></script>
@unless ($sentTo)
{!! NoCaptcha::renderJs() !!}
@endunless
@endsection
