@component('mail::message', ['unsubscribeUrl' => $unsubscribeUrl ?? null])
Hello {{ $user->name }},

**{{ $eventName }}**, which you said you're going to, has been removed from {{ $site }}.

**It was listed for:** {{ implode('; ', $was->dateLabels()) }}@if ($was->venue) at {{ $was->venue }}@endif


It may have been cancelled, or listed twice by mistake. Please check with the venue or organizer before you go.

Thanks!  
{{ $site }}  
{{ $url }}
@endcomponent
