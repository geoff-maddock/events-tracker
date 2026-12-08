<!-- Series Card Component -->
<article class="event-card-tw group" id="series-card-{{ $series->id }}">
<div class="event-card-layout-tw">
    <!-- Series Image: the whole picture, never cropped -->
    <x-card-media class="event-card-media-tw" :photo="$series->getPrimaryPhoto()" :alt="$series->name"
        :href="route('series.show', $series)" icon="bi-collection"
        :caption="$series->occurrenceType->name.' '.$series->occurrence_repeat.' - '.$series->name.' @ '.($series->venueLabel() ?? '')">
        <!-- Visibility Badge -->
        @if ($series->visibility->name !== 'Public')
        <div class="absolute top-2 left-2">
            <span class="badge-tw badge-warning-tw">{{ $series->visibility->name }}</span>
        </div>
        @endif

        <!-- Cancelled Badge -->
        @if ($series->cancelled_at != NULL)
        <div class="absolute top-2 left-2">
            <span class="badge-tw badge-destructive-tw">Cancelled</span>
        </div>
        @endif
    </x-card-media>

    <!-- Follow/Unfollow Button -->
    <div class="card-action-tw">
            @if ($signedIn)
                @if (in_array($series->id, $user->followedIds('series'), true))
                <a href="{!! route('series.unfollow', ['id' => $series->id]) !!}"
                    data-target="#series-card-{{ $series->id }}"
                    class="ajax-action p-2 bg-background/80 rounded-full hover:bg-background transition-colors"
                    title="Click to unfollow">
                    <i class="bi bi-dash-circle-fill text-primary text-lg"></i>
                </a>
                @else
                <a href="{!! route('series.follow', ['id' => $series->id]) !!}" 
                    data-target="#series-card-{{ $series->id }}" 
                    class="ajax-action p-2 bg-background/80 rounded-full hover:bg-background transition-colors"
                    title="Click to follow">
                    <i class="bi bi-plus-circle text-muted-foreground hover:text-primary text-lg"></i>
                </a>
                @endif
            @else
                <a href="{!! route('login') !!}"
                    class="p-2 pointer-coarse:p-3 bg-background/80 rounded-full hover:bg-background transition-colors"
                    title="Sign in to follow">
                    <i class="bi bi-plus-circle text-muted-foreground hover:text-primary text-lg"></i>
                </a>
            @endif
    </div>

    <!-- Card Content -->
    <div class="event-card-content-tw">
        <!-- Occurrence Type Badge -->
        <div class="mb-2">
            <span class="badge-tw badge-accent-tw text-xs">
                {{ $series->occurrenceType->name }} {{ $series->occurrence_repeat }}
            </span>
        </div>

        <!-- Series Title -->
        <h3 class="event-card-title-tw mb-2 line-clamp-2">
            <a href="{{ route('series.show', $series) }}">{{ $series->name }}</a>
        </h3>

        <!-- Short Description -->
        @if ($series->short)
        <p class="card-grid-only-tw text-sm text-muted-foreground mb-3 line-clamp-2">{{ $series->short }}</p>
        @endif

        <!-- Series Meta Info -->
        <div class="card-meta-tw space-y-2 text-sm text-muted-foreground mb-4">

            <!-- Next Edition Bar -->
            @php $nextEvent = $series->nextPublicEvent(); @endphp
            @if ($nextEvent)
            {{-- a compact row has room for the date only --}}
            <div class="card-list-only-tw items-center gap-2">
                <i class="bi bi-calendar-event" aria-hidden="true"></i>
                <a href="{{ route('events.show', [$nextEvent->slug]) }}" class="hover:text-primary whitespace-nowrap">Next: {{ $nextEvent->cardDateLabel($nextEvent->start_at->format('H:i') !== '00:00') }}</a>
            </div>
            <div class="card-grid-only-tw rounded-lg border border-primary/30 bg-primary/5 px-3 py-2 flex items-start gap-2">
                <i class="bi bi-calendar-event text-primary mt-0.5 flex-shrink-0"></i>
                <div class="min-w-0">
                    <div class="text-xs font-semibold text-primary uppercase tracking-wide mb-0.5">Next Edition</div>
                    <div class="flex flex-wrap items-center gap-x-1 text-sm">
                        <span class="font-medium text-foreground">{{ $nextEvent->start_at->format('D, M j, Y') }}</span>
                        @if ($nextEvent->start_at->format('H:i') !== '00:00')
                        <span class="text-muted-foreground">&middot; {{ $nextEvent->start_at->format('g:i A') }}</span>
                        @endif
                    </div>
                    <a href="{{ route('events.show', [$nextEvent->slug]) }}" class="text-primary hover:underline text-sm truncate block">{{ $nextEvent->name }}</a>
                </div>
            </div>
            @elseif ($series->occurrenceType->name !== 'No Schedule' && $series->cancelled_at === null && ($nextDate = $series->cycleFromFoundedAt()))
            <div class="card-grid-only-tw rounded-lg border border-border bg-muted/50 px-3 py-2 flex items-start gap-2">
                <i class="bi bi-calendar3 text-muted-foreground mt-0.5 flex-shrink-0"></i>
                <div class="min-w-0">
                    <div class="text-xs font-semibold text-muted-foreground uppercase tracking-wide mb-0.5">Next Edition</div>
                    <div class="flex flex-wrap items-center gap-x-1 text-sm">
                        <span class="font-medium text-foreground">{{ $nextDate->format('D, M j, Y') }}</span>
                        @if ($series->start_at && $series->start_at->format('H:i') !== '00:00')
                        <span class="text-muted-foreground">&middot; {{ $series->start_at->format('g:i A') }}</span>
                        @endif
                    </div>
                    <span class="badge-tw badge-secondary-tw text-xs mt-0.5 inline-block">Not yet created as event</span>
                </div>
            </div>
            @endif

            <!-- Venue -->
            @if ($venue = $series->venue)
            <div class="flex items-center gap-2 min-w-0">
                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                <a href="/entities/{{ urlencode($series->venue->slug) }}" class="hover:text-primary truncate">{{ $series->venue->name }}</a>
                @if ($series->venue->getPrimaryLocationMap())
                <a href="{{ $series->venue->getPrimaryLocationMap() }}" target="_blank" rel="noopener" title="{{ $series->venue->getPrimaryLocationAddress() }}" aria-label="Map for {{ $series->venue->name }}" class="card-grid-only-tw text-primary hover:text-primary/90">
                    <i class="bi bi-box-arrow-up-right text-xs"></i>
                </a>
                @endif
            </div>
            @elseif ($series->venueLabel())
            <div class="flex items-center gap-2">
                <i class="bi bi-geo-alt"></i>
                <span>{{ $series->venueLabel() }}</span>
            </div>
            @endif

            <!-- Cancelled Date -->
            @if ($series->cancelled_at != NULL)
            <div class="flex items-center gap-2">
                <i class="bi bi-x-circle"></i>
                <span>Cancelled {{ $series->cancelled_at ? $series->cancelled_at->format('l F jS Y') : 'unknown' }}</span>
            </div>
            @endif
        </div>

        {{-- Chips: one link each. The grid shows up to four performers and four tags,
             a compact row the first three performers. --}}
        {{-- the venue has its own line above --}}
        @php $cardEntities = $series->entities->where('id', '!=', $series->venue_id)->values(); @endphp
        @unless ($cardEntities->isEmpty())
        <div class="card-chips-tw flex flex-wrap gap-1 mb-2">
            @foreach ($cardEntities->take(4) as $entity)
                <x-entity-badge :entity="$entity" plain @class(['card-grid-only-tw' => $loop->index === 3]) />
            @endforeach
            @if ($cardEntities->count() > 4)
            <span class="card-grid-only-tw badge-tw badge-secondary-tw text-xs">+{{ $cardEntities->count() - 4 }}</span>
            @endif
            @if ($cardEntities->count() > 3)
            <span class="card-list-only-tw badge-tw badge-secondary-tw text-xs">+{{ $cardEntities->count() - 3 }}</span>
            @endif
        </div>
        @endunless

        <!-- Tags -->
        @unless ($series->tags->isEmpty())
        <div class="card-grid-only-tw flex flex-wrap gap-1 mt-auto pt-2">
            @foreach ($series->tags->take(4) as $tag)
                <x-tag-badge :tag="$tag" context="series" plain />
            @endforeach
            @if ($series->tags->count() > 4)
            <span class="badge-tw badge-secondary-tw text-xs">+{{ $series->tags->count() - 4 }}</span>
            @endif
        </div>
        @endunless
    </div>

    <!-- Card Footer Actions -->
    <div class="card-grid-only-tw px-4 py-3 border-t border-border flex items-center justify-between">
        <div class="flex items-center gap-2">
            <!-- Edit Button -->
            @if ($signedIn && $user->can('update', $series))
            <a href="{{ route('series.edit', ['series' => $series->slug]) }}"
                class="text-muted-foreground hover:text-primary transition-colors"
                title="Edit this series">
                <i class="bi bi-pencil"></i>
            </a>
            @endif

            <!-- Create Occurrence Button -->
            @if ($signedIn && $user->can('update', $series))
            <a href="{{ route('series.createOccurrence', ['id' => $series->id]) }}"
                class="text-muted-foreground hover:text-primary transition-colors"
                title="Create next occurrence">
                <i class="bi bi-calendar-plus"></i>
            </a>
            @endif

            <!-- Auto Relate (admin only, search results) -->
            @if (!empty($autoRelateKeyword) && $signedIn && $user->can('show_admin'))
            <a data-method="post" href="{!! route('pages.relateSeries', ['id' => $series->id, 'keyword' => $autoRelateKeyword]) !!}"
                class="text-muted-foreground hover:text-primary transition-colors"
                title="Auto relate matching events to {{ $series->name }}">
                <i class="bi bi-link-45deg"></i>
            </a>
            @endif
        </div>
    </div>
</div>
</article>
