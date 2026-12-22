@extends('layouts.app-tw')

@section('title', 'Event Feed')

@section('content')
<div class="max-w-4xl mx-auto">
    <x-page-header title="Event Feed" />

    @if (count($events) > 0)
        <div class="space-y-6" data-list-items="{{ $listState ?? '' }}">
            @php $month = ''; @endphp
            @foreach ($events as $event)
                @if ($month != $event->start_at->format('F Y'))
                    @php $month = $event->start_at->format('F Y'); @endphp
                    <h2 data-list-heading class="text-xl font-semibold text-primary border-b border-border pb-2 mt-8 first:mt-0">
                        {{ $month }}
                    </h2>
                @endif

                <div class="card-tw p-4">
                    <div class="text-sm text-muted-foreground mb-1">
                        {{ $event->start_at->format('l, F jS Y') }}
                        @if ($event->start_at)
                            at {{ $event->start_at->format('g:i A') }}
                        @endif
                    </div>

                    <h3 class="text-lg font-semibold text-foreground">
                        <a href="{{ url('/events/' . $event->id) }}" class="hover:text-primary transition-colors">
                            {{ $event->name }}
                        </a>
                    </h3>

                    @if (!empty($event->series_id) && !empty($event->series))
                        <div class="text-sm text-muted-foreground">
                            <a href="{{ route('series.show', $event->series) }}" class="text-primary hover:underline">
                                {{ $event->series->name }}
                            </a> series
                        </div>
                    @endif

                    <div class="flex flex-wrap gap-2 mt-2 text-sm">
                        @if ($event->eventType)
                            <span class="badge-tw badge-secondary-tw">{{ $event->eventType->name }}</span>
                        @endif

                        @if ($price = $event->doorPriceLabel())
                            <span class="badge-tw badge-primary-tw">{{ $price }}</span>
                        @endif
                    </div>

                    @if ($event->venueLabel())
                        <div class="text-sm text-muted-foreground mt-2">
                            <i class="bi bi-geo-alt mr-1"></i>
                            {{ $event->venueLabel() }}
                            @if ($event->venue?->getPrimaryLocationAddress())
                                - {{ $event->venue->getPrimaryLocationAddress() }}
                            @endif
                        </div>
                    @endif

                    @unless ($event->entities->isEmpty())
                        <div class="mt-2">
                            <span class="text-sm text-muted-foreground">Related:</span>
                            @foreach ($event->entities as $entity)
                                <x-entity-badge :entity="$entity" context="events" variant="secondary" />
                            @endforeach
                        </div>
                    @endunless

                    @unless ($event->tags->isEmpty())
                        <div class="mt-2">
                            <span class="text-sm text-muted-foreground">Tags:</span>
                            @foreach ($event->tags as $tag)
                                <x-tag-badge :tag="$tag" context="events" variant="primary" />
                            @endforeach
                        </div>
                    @endunless

                    @if ($event->primary_link)
                        <div class="mt-2 text-sm">
                            <a href="{{ $event->primary_link }}" target="_blank" class="text-primary hover:underline">
                                <i class="bi bi-link-45deg mr-1"></i>{{ $event->primary_link }}
                            </a>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        <x-list-more :paginator="$events" />

    @else
        <x-empty-state icon="bi-calendar-x" boxed compact>No events listed.</x-empty-state>
    @endif

    {{-- outside the list: a page past the end still needs its way back --}}
    @if ($events->previousPageUrl() || $events->hasMorePages())
        <nav aria-label="Pages" data-list-pages class="flex items-center justify-between mt-8">
            @if ($events->previousPageUrl())
                <x-ui.button variant="secondary" href="{{ $events->previousPageUrl() }}" rel="prev">
                    <i class="bi bi-chevron-left mr-1"></i>Previous
                </x-ui.button>
            @else
                <span></span>
            @endif
            @if ($events->hasMorePages())
                <x-ui.button variant="secondary" href="{{ $events->nextPageUrl() }}" rel="next">
                    Next<i class="bi bi-chevron-right ml-1"></i>
                </x-ui.button>
            @endif
        </nav>
    @endif
</div>
@stop
