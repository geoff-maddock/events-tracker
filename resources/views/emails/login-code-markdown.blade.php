@component('mail::message')
Your code to sign in to {{ $site }} is:

# {{ $code }}

Type it on the page where you asked for it. It works once, for {{ $minutes }} minutes. If you're new here, it also creates your account.

Didn't ask for this? You can ignore this email. Never give the code to anyone who asks you for it.

{{ $site }}
{{ $url }}
@endcomponent
