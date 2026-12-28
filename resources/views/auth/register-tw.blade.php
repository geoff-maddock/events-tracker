@extends('layouts.app-tw')

@section('title', 'Register')

@section('session-messages', 'inline')

@section('content')
<div class="min-h-[70vh] flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md">
        <div class="bg-card rounded-lg border border-border shadow-sm p-5 sm:p-8">
            <x-page-header title="Create Account" center>Join our community today</x-page-header>

            {{-- a guest clicked Follow or "I'm going" (#2578): done once the email is verified --}}
            @if (!empty($pendingPrompt))
                <div class="mb-6 p-4 bg-primary/10 border border-primary/20 rounded-lg" data-pending-action>
                    <div class="flex items-start gap-3">
                        <i class="bi bi-star text-primary mt-0.5" aria-hidden="true"></i>
                        <div class="space-y-1">
                            <p class="font-medium text-foreground">{{ $pendingPrompt }}</p>
                            <p class="text-sm text-muted-foreground">We'll do it as soon as your email is confirmed, and bring you back to the page.</p>
                        </div>
                    </div>
                </div>
            @endif

            {{-- what an account adds: browsing needs none (#2511) --}}
            <ul class="mb-8 space-y-2 text-sm text-foreground" aria-label="With an account you can">
                <li class="flex items-start gap-2"><i class="bi bi-bell text-primary mt-0.5" aria-hidden="true"></i><span>Follow artists, venues and series, and get their new dates by email</span></li>
                <li class="flex items-start gap-2"><i class="bi bi-star text-primary mt-0.5" aria-hidden="true"></i><span>Keep a list of the shows you're going to</span></li>
                <li class="flex items-start gap-2"><i class="bi bi-plus-circle text-primary mt-0.5" aria-hidden="true"></i><span>Add events, series and venues yourself</span></li>
            </ul>

            @include('partials.session-messages')

            {{-- the quick way (#2581): no password, no link to click in another app --}}
            <x-ui.button :href="route('login.code')" class="w-full">
                <i class="bi bi-envelope" aria-hidden="true"></i>
                Sign up with a code by email
            </x-ui.button>
            <p class="mt-2 mb-6 text-center text-sm text-muted-foreground">Just your email address, no password.</p>

            <div class="mb-6 flex items-center gap-3 text-sm text-muted-foreground">
                <span class="h-px flex-1 bg-border"></span>
                or choose a password
                <span class="h-px flex-1 bg-border"></span>
            </div>

            <form method="POST" action="{{ url('/register') }}" class="space-y-6">
                @csrf
                <input type="hidden" name="{{ \App\Services\Signup\SignupFormToken::FIELD }}" value="{{ $formToken }}">

                {{-- honeypot (#2312): moved off-screen rather than display:none, which some bots skip --}}
                <div aria-hidden="true" style="position:absolute; left:-10000px; width:1px; height:1px; overflow:hidden;">
                    <label for="{{ \App\Services\Signup\SignupFormToken::HONEYPOT }}">Leave this field empty</label>
                    <input type="text" name="{{ \App\Services\Signup\SignupFormToken::HONEYPOT }}" id="{{ \App\Services\Signup\SignupFormToken::HONEYPOT }}" value="" tabindex="-1" autocomplete="off">
                </div>

                <x-ui.form-group name="name" label="Name" :error="$errors->first('name')" required>
                    <x-ui.input
                        type="text"
                        name="name"
                        id="name"
                        :value="old('name')"
                        placeholder="Enter your name"
                        :hasError="$errors->has('name')"
                        autocomplete="name"
                        required />
                </x-ui.form-group>

                <x-ui.form-group name="email" label="Email Address" :error="$errors->first('email')" required>
                    <x-ui.input
                        type="email"
                        name="email"
                        id="email"
                        :value="old('email')"
                        placeholder="Enter your email address"
                        :hasError="$errors->has('email')"
                        autocomplete="email"
                        required />
                </x-ui.form-group>

                <x-ui.form-group name="password" label="Password" :error="$errors->first('password')" required>
                    <x-ui.input
                        type="password"
                        name="password"
                        id="password"
                        placeholder="Create a password"
                        :hasError="$errors->has('password')"
                        autocomplete="new-password"
                        required />
                </x-ui.form-group>

                <x-ui.form-group name="password_confirmation" for="password-confirm" label="Confirm Password" required>
                    <x-ui.input
                        type="password"
                        name="password_confirmation"
                        id="password-confirm"
                        placeholder="Confirm your password"
                        autocomplete="new-password"
                        required />
                </x-ui.form-group>

                {{-- the widget is a fixed 304px: scaled down where the card has less room than that (under 410px wide) --}}
                <div class="flex justify-center max-[410px]:scale-[0.85] max-[362px]:scale-[0.7]">
                    {!! NoCaptcha::display() !!}
                </div>

                <x-ui.button type="submit" variant="default" class="w-full">
                    Create Account
                </x-ui.button>

                <p class="text-center text-sm text-muted-foreground">
                    Already have an account?
                    <a href="{{ url('/login') }}" class="text-primary hover:underline font-medium">Sign In</a>
                </p>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts.footer')
{!! NoCaptcha::renderJs() !!}
@endsection
