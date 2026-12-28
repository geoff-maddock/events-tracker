{{--
    Messages a redirect left in the session with ->with('error', ...) or ->with('status', ...):
    the expired-session notice, account and email-verification results. Unlike the flash()
    toast they stay on the page until the next one. A form's validation errors are summarised
    here too. The layout shows them above the content;
    a page that places them itself includes this partial and sets
    @section('session-messages', 'inline').
--}}
@if (session('error'))
    <div class="mb-6 p-4 bg-destructive/10 border border-destructive/20 rounded-lg" role="alert">
        <div class="flex items-center gap-3">
            <i class="bi bi-exclamation-triangle text-destructive" aria-hidden="true"></i>
            <span class="text-destructive">{{ session('error') }}</span>
        </div>
    </div>
@endif

@if (session('status'))
    <div class="mb-6 p-4 bg-success/10 border border-success/20 rounded-lg" role="status">
        <div class="flex items-center gap-3">
            <i class="bi bi-check-circle text-success" aria-hidden="true"></i>
            <span class="text-success">{{ session('status') }}</span>
        </div>
    </div>
@endif

{{-- just signed up with an emailed code (#2581): the account has a made-up name --}}
@if (session('new_code_account') && auth()->check())
    <div class="mb-6 p-4 bg-success/10 border border-success/20 rounded-lg" role="status">
        <div class="flex items-center gap-3">
            <i class="bi bi-check-circle text-success" aria-hidden="true"></i>
            <span class="text-foreground">
                Your account is ready. You're {{ auth()->user()->name }} for now:
                <a href="{{ route('users.edit', auth()->user()) }}" class="text-primary hover:underline font-medium">choose your name</a>.
            </span>
        </div>
    </div>
@endif

@include('partials.form-errors')
