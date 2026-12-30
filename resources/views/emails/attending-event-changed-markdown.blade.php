@component('mail::message', ['unsubscribeUrl' => $unsubscribeUrl ?? null])
Hello {{ $user->name }},

@if ($now->cancelled)
**{{ $event->name }}**, which you said you're going to, has been cancelled.

**It was planned for:** {{ implode('; ', $before->dateLabels()) }}@if ($before->venue) at {{ $before->venue }}@endif

@else
@if ($before->cancelled)
**{{ $event->name }}**, which you said you're going to, was cancelled and is now back on.
@else
**{{ $event->name }}**, which you said you're going to, has changed.
@endif

**When:** {{ implode('; ', $now->dateLabels()) ?: ($event->start_at?->format('l F jS Y, g:i A') ?? 'to be announced') }}
@if ($dateMoved)
*(was {{ implode('; ', $before->dateLabels()) }})*
@endif

**Where:** {{ $now->venue ?? 'to be announced' }}
@if ($venueMoved)
*(was {{ $before->venue ?? 'to be announced' }})*
@endif

@endif
@component('mail::button', ['url' => $url.'events/'.$event->slug])
View the event
@endcomponent

@unless ($now->cancelled)
If you can't make it any more, you can take yourself off the list on the event's page.

@endunless
Thanks!  
{{ $site }}  
{{ $url }}
@endcomponent
