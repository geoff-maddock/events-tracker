{{-- $wrapped: UserWrappedService::emailLineFor(), null outside the first week of January --}}
@if (!empty($wrapped))
@if ($wrapped['own'])
**Your {{ $wrapped['year'] }} in shows:** see the venues, nights and genres you went out for, through January {{ \App\Services\UserWrappedService::LAST_OFFER_DAY }}. [Open your Wrapped]({!! $wrapped['url'] !!})
@else
**The city's {{ $wrapped['year'] }} in shows:** the busiest nights, rooms and genres of the year. [Watch the {{ $wrapped['year'] }} Wrapped]({!! $wrapped['url'] !!})
@endif

@endif
