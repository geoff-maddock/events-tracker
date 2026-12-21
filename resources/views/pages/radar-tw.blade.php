@extends('layouts.app-tw')

@section('title', 'Your Radar')

@section('content')
<div class="max-w-[2400px] mx-auto space-y-8">
    <!-- Header -->
    <div class="text-center mb-8">
        <x-page-header title="Your Radar" center flush>Stay up to date with events and activities that matter to you</x-page-header>

        <x-card-view-switch class="mt-4" />

        <!-- Quick Links Navigation -->
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            @if ($attendingEvents->isNotEmpty() || $hasFollowedContent)
                @include('player.launch-tw', ['query' => ['source' => 'radar'], 'label' => 'Play my radar'])
            @endif
            @can('admin')
            @if ($hasFollowedContent)
                <a href="{{ route('posters.following') }}" class="inline-flex items-center px-4 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors text-sm" data-poster-link>
                    <i class="bi bi-image mr-2" aria-hidden="true"></i>
                    Poster of what I follow
                </a>
            @endif
            @endcan
            @if ($attendingEvents->isNotEmpty())
                <a href="#attending-events" class="inline-flex items-center gap-2 px-4 py-2 bg-card border border-border rounded-lg text-sm hover:bg-accent transition-colors">
                    <i class="bi bi-calendar-check text-primary"></i>
                    <span>Your Events</span>
                </a>
            @endif

            @if ($hasFollowedContent)
                <a href="#recommended-events" class="inline-flex items-center gap-2 px-4 py-2 bg-card border border-border rounded-lg text-sm hover:bg-accent transition-colors">
                    <i class="bi bi-tags text-success"></i>
                    <span>Recommended</span>
                </a>
            @endif

            <a href="#recent-events" class="inline-flex items-center gap-2 px-4 py-2 bg-card border border-border rounded-lg text-sm hover:bg-accent transition-colors">
                <i class="bi bi-clock-history text-muted-foreground"></i>
                <span>Recent Events</span>
            </a>

            <a href="{{ route('events.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-card border border-border rounded-lg text-sm hover:bg-accent transition-colors">
                <i class="bi bi-calendar-event text-warning"></i>
                <span>All Events</span>
            </a>
        </div>
    </div>

    <!-- Events You're Attending -->
    @if ($attendingEvents->isNotEmpty())
        <section id="attending-events" class="card-tw p-6">
            <h2 class="text-2xl font-semibold text-foreground mb-4 flex items-center gap-2">
                <i class="bi bi-calendar-check text-primary"></i>
                Events You're Attending
            </h2>
            <div class="event-grid-tw">
                @foreach ($attendingEvents as $event)
                    @include('events.card-tw', ['event' => $event])
                @endforeach
            </div>
        </section>
    @endif

    <!-- Recommended Events -->
    @if ($hasFollowedContent)
        <section id="recommended-events" class="card-tw p-6">
            <h2 class="text-2xl font-semibold text-foreground mb-2 flex items-center gap-2">
                <i class="bi bi-tags text-success"></i>
                Recommended for You
            </h2>
            <p class="text-sm text-muted-foreground mb-4">
                Based on the artists, venues, tags and series you follow
            </p>
            @if ($recommendedEvents->isNotEmpty())
                <div class="event-grid-tw">
                    @foreach ($recommendedEvents as $event)
                        @include('events.card-tw', ['event' => $event])
                    @endforeach
                </div>
            @else
                <x-empty-state compact>
                    No recommendations found at this time.
                    <x-slot:actions>
                        <p class="text-sm text-muted-foreground">Check back later as new events are added!</p>
                    </x-slot:actions>
                </x-empty-state>
            @endif
        </section>
    @endif

    <!-- Get Started Section (when no activity) -->
    @if ($attendingEvents->isEmpty() && !$hasFollowedContent)
        <section id="get-started" class="card-tw p-8 bg-gradient-to-br from-primary/5 to-accent/10 text-center">
            <h2 class="text-2xl font-semibold text-foreground mb-4">Get Started with Your Radar</h2>
            <p class="text-muted-foreground mb-6">
                Personalize your experience by attending events and following your favorite artists, venues and tags
            </p>
            <div class="flex flex-col sm:flex-row gap-4 justify-center items-center">
                <x-ui.button variant="default" href="{{ route('events.index') }}">
                    <i class="bi bi-calendar-event mr-2"></i>
                    Browse Events
                </x-ui.button>
                <x-ui.button variant="secondary" href="{{ route('entities.index') }}">
                    <i class="bi bi-people mr-2"></i>
                    Follow artists &amp; venues
                </x-ui.button>
                <x-ui.button variant="secondary" href="{{ route('tags.index') }}">
                    <i class="bi bi-tags mr-2"></i>
                    Follow Tags
                </x-ui.button>
            </div>
            <x-help-video key="follow" class="mt-6" />
        </section>
    @endif

    <!-- Recently Added Events -->
    <section id="recent-events" class="card-tw p-6">
        <h2 class="text-2xl font-semibold text-foreground mb-2 flex items-center gap-2">
            <i class="bi bi-clock-history text-muted-foreground"></i>
            Recently Added Events
        </h2>
        <p class="text-sm text-muted-foreground mb-4">
            Discover the latest events added to {{ config('app.app_name') }}
        </p>
        @if ($recentEvents->isNotEmpty())
            <div class="event-grid-tw">
                @foreach ($recentEvents as $event)
                    @include('events.card-tw', ['event' => $event])
                @endforeach
            </div>
            <div class="mt-6 text-center">
                <x-ui.button variant="secondary" href="{{ route('events.index') }}">
                    View All Events
                </x-ui.button>
            </div>
        @else
            <x-empty-state compact>No recent events found.</x-empty-state>
        @endif
    </section>
</div>
@stop
