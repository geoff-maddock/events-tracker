<!-- Event Card Component -->
<article class="event-card-tw group {{ $event->visibility->name === 'Cancelled' ? 'opacity-50' : '' }}" id="event-card-{{ $event->id }}" data-card="event">
{{-- the day, above the first poster of each day in the posters view (#2533); only a
     list in date order passes one, and '' is the empty bar that keeps a row level --}}
@isset($dateBar)
<div data-list-heading @class(['card-date-bar-tw', 'card-date-bar-weekend-tw' => $dateBar !== '' && ($dateBarWeekend ?? false), 'card-date-bar-empty-tw' => $dateBar === ''])>@if ($dateBar !== ''){{ $dateBar }}@else&nbsp;@endif</div>
@endisset
<div class="event-card-layout-tw">
    <!-- Event Image: the whole flyer, never cropped -->
    <x-card-media class="event-card-media-tw" :photo="$event->getPrimaryPhoto()" :alt="$event->name"
        :href="route('events.show', [$event->slug])" icon="bi-calendar-event"
        :caption="$event->display_start_at->format('l F jS Y').' - '.$event->name.' @ '.($event->venueLabel() ?? '')">
        <!-- Cancelled Badge -->
        @if ($event->visibility->name === 'Cancelled')
        <div class="absolute top-2 left-2">
            <span class="badge-tw badge-destructive-tw">Cancelled</span>
        </div>
        @elseif ($event->visibility->name !== 'Public')
        <div class="absolute top-2 left-2">
            <span class="badge-tw badge-warning-tw">{{ $event->visibility->name }}</span>
        </div>
        @endif
    </x-card-media>

    <!-- Favorite/Attend Button -->
    <div class="card-action-tw">
            @if ($signedIn)
                @if ($response = $event->getEventResponse($user))
                <a href="{!! route('events.unattend', ['id' => $event->id]) !!}"
                    data-target="#event-card-{{ $event->id }}"
                    class="ajax-action p-2 bg-background/80 rounded-full hover:bg-background transition-colors"
                    title="{{ $response->responseType->name }} — click to remove"
                    aria-label="{{ $response->responseType->name }} {{ $event->name }} — click to remove">
                    <i class="bi bi-star-fill text-primary text-lg" aria-hidden="true"></i>
                </a>
                @else
                <a href="{!! route('events.attend', ['id' => $event->id]) !!}"
                    data-target="#event-card-{{ $event->id }}"
                    class="ajax-action p-2 bg-background/80 rounded-full hover:bg-background transition-colors"
                    title="Mark as attending"
                    aria-label="Mark {{ $event->name }} as attending">
                    <i class="bi bi-star text-muted-foreground hover:text-primary text-lg" aria-hidden="true"></i>
                </a>
                @endif
            @else
                {{-- sign in, then they're on the list and back on this page (#2578).
                     Route::has guard: pending-action.start was added in #2578, so in the
                     window just after a deploy — before the compiled route cache is rebuilt
                     — it was not yet registered and these high-traffic cards fataled with
                     "Route [pending-action.start] not defined" (EVENTREPO-10E). Fall back to
                     plain sign-in until the route resolves; the CTA still works. --}}
                <a href="{!! Route::has('pending-action.start') ? route('pending-action.start', ['action' => 'attend', 'type' => 'event', 'id' => $event->id]) : route('login') !!}"
                    rel="nofollow"
                    class="p-2 pointer-coarse:p-3 bg-background/80 rounded-full hover:bg-background transition-colors"
                    title="Sign in to mark as attending"
                    aria-label="Sign in to mark {{ $event->name }} as attending">
                    <i class="bi bi-star text-muted-foreground hover:text-primary text-lg" aria-hidden="true"></i>
                </a>
            @endif
            <!-- Play, in the compact rows; the grid has it in the footer (#2616) -->
            @if ($event->hasMusic())
            <div class="card-list-only-tw justify-center">
                @include('player.launch-tw', ['query' => ['source' => 'event', 'id' => $event->id], 'mode' => 'play-now', 'label' => 'Play: '.$event->name, 'variant' => 'icon'])
            </div>
            @endif
    </div>

    <!-- Card Content -->
    <div class="event-card-content-tw">
        <!-- Event Title -->
        <h3 class="event-card-title-tw mb-2 line-clamp-2">
            <a href="{{ route('events.show', [$event->slug]) }}">{{ $event->name }}</a>
        </h3>

        <!-- Short Description -->
        @if ($event->short)
        <p class="card-grid-only-tw text-sm text-muted-foreground mb-3 line-clamp-2">{{ $event->short }}</p>
        @endif

        <!-- Event Type -->
        <div class="card-grid-only-tw mb-3">
            <a href="/events/type/{{ $event->eventType->slug }}" class="text-sm text-muted-foreground hover:text-primary">
                {{ $event->eventType->name }}
            </a>
        </div>

        <!-- Event Meta Info -->
        <div class="card-meta-tw space-y-2 text-sm text-muted-foreground mb-4">
            <!-- Date & Time: short, so it stays on one line; the full date is on the event's page -->
            <div class="flex items-center gap-2">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                <a href="/events/by-date/{!! $event->display_start_at->format('Y') !!}/{!! $event->display_start_at->format('m') !!}/{!! $event->display_start_at->format('d') !!}" class="hover:text-primary whitespace-nowrap"
                    title="{{ $event->isAllDay() ? $event->cardDateLabel() : $event->display_start_at->format('l, F j, Y').' at '.$event->display_start_at->format('g:i A').($event->end_at && !$event->isMultiDate() ? ' - '.$event->end_at->format('g:i A') : '') }}">
                    <time datetime="{{ $event->display_start_at->toIso8601String() }}">{{ $event->cardDateLabel() }}</time>
                </a>
                @if ($event->isMultiDate())
                <a href="/events/{{ $event->slug }}" class="text-xs text-muted-foreground hover:text-primary whitespace-nowrap" title="This event has more than one date">+ more dates</a>
                @endif
            </div>

            <!-- Venue -->
            @if ($event->venue)
            <div class="flex items-center gap-2 min-w-0">
                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                <a href="/entities/{{ $event->venue->slug }}" class="hover:text-primary truncate">{{ $event->venue->name }}</a>
                @if ($event->venue->getPrimaryLocationMap())
                <a href="{{ $event->venue->getPrimaryLocationMap() }}" target="_blank" rel="noopener"
                    title="{{ $event->venue->getPrimaryLocationAddress() }}"
                    aria-label="Map for {{ $event->venue->name }}"
                    class="card-grid-only-tw p-1 pointer-coarse:p-3 rounded text-primary hover:text-primary/90">
                    <i class="bi bi-box-arrow-up-right text-xs" aria-hidden="true"></i>
                </a>
                @endif
            </div>
            @elseif ($event->venueLabel())
            <div class="flex items-center gap-2">
                <i class="bi bi-geo-alt"></i>
                <span>{{ $event->venueLabel() }}</span>
            </div>
            @endif

            <!-- Age Restriction -->
            @if (isset($event->min_age))
            <div class="card-grid-only-tw flex items-center gap-2">
                <i class="bi bi-person-badge" aria-hidden="true"></i>
                <span>{{ $event->age_format }}</span>
            </div>
            @endif

            <!-- Price -->
							<!-- Price -->
							@if (isset($event->presale_price) || isset($event->door_price) || $event->ticket_link)
							<div class="card-grid-only-tw flex items-center gap-2">
								@if (isset($event->presale_price) || isset($event->door_price))
								<i class="bi bi-cash h-4 w-4 text-muted-foreground"></i>
									@if (isset($event->presale_price))
									<span class="text-success">
										Presale: {{ $event->presalePriceLabel() }}
									</span>
									@endif
									@if (isset($event->door_price))
									<span class="text-muted-foreground">
										Door: {{ $event->doorPriceLabel() }}
									</span>
									@endif
								@endif
								@if ($ticket = $event->getTicketTrackingLink())
								<a href="{{ $ticket }}" target="_blank" rel="noopener noreferrer"
									class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors text-muted-foreground"
									title="Buy tickets for {{ $event->name }}"
									aria-label="Buy tickets for {{ $event->name }}">
									<i class="bi bi-ticket-perforated" aria-hidden="true"></i>
									<span class="text-sm">Buy Tickets</span>
								</a>
								@endif
							</div>
							@endif
        </div>

        {{-- Chips: one link each. The grid shows up to four performers and four tags,
             a compact row the first three performers. --}}
        {{-- the venue has its own line above --}}
        @php $cardEntities = $event->entities->where('id', '!=', $event->venue_id)->values(); @endphp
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
        @unless ($event->tags->isEmpty())
        <div class="card-grid-only-tw flex flex-wrap gap-1 pt-2">
            @foreach ($event->tags->take(4) as $tag)
                <x-tag-badge :tag="$tag" context="events" plain />
            @endforeach
            @if ($event->tags->count() > 4)
            <span class="badge-tw badge-secondary-tw text-xs">+{{ $event->tags->count() - 4 }}</span>
            @endif
        </div>
        @endunless
    </div>

    <!-- Card Footer Actions -->
    <div class="card-grid-only-tw px-4 py-3 border-t border-border flex items-center justify-between">
        <div class="flex items-center gap-2">
            <!-- Play: its music goes to the site's player, which starts it (#2616) -->
            @if ($event->hasMusic())
            @include('player.launch-tw', ['query' => ['source' => 'event', 'id' => $event->id], 'mode' => 'play-now', 'label' => 'Play', 'hint' => $event->name, 'variant' => 'card'])
            @endif

            <!-- Edit Button -->
            @if ($signedIn && $user->can('update', $event))
            <a href="{{ route('events.edit', ['event' => $event->slug]) }}"
                class="p-2 rounded-lg text-muted-foreground hover:text-primary transition-colors"
                title="Edit {{ $event->name }}"
                aria-label="Edit {{ $event->name }}">
                <i class="bi bi-pencil" aria-hidden="true"></i>
            </a>
            @endif

            <!-- Thread Link -->
            @if ($thread = $event->threads->first())
            <a href="{{ route('threads.show', ['thread' => $thread->id]) }}"
                class="p-2 rounded-lg text-muted-foreground hover:text-primary transition-colors"
                title="Discussion for {{ $event->name }}"
                aria-label="Discussion for {{ $event->name }}">
                <i class="bi bi-chat" aria-hidden="true"></i>
            </a>
            @endif

            <!-- External Link -->
            @if ($link = $event->primary_link)
            <a href="{{ $link }}" target="_blank" rel="noopener"
                class="p-2 rounded-lg text-muted-foreground hover:text-primary transition-colors"
                title="External link for {{ $event->name }}"
                aria-label="External link for {{ $event->name }}">
                <i class="bi bi-link-45deg" aria-hidden="true"></i>
            </a>
            @endif
        </div>

        <!-- Series Link -->
        @if (!empty($event->series))
        <a href="{{ route('series.show', $event->series) }}" class="text-xs text-muted-foreground hover:text-primary">
            Part of {{ $event?->series?->name }}
        </a>
        @endif
    </div>

</div>
</article>
