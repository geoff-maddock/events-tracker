@extends('layouts.app-tw')

@section('title', $entity->getSeoTitleFormat())

@section('og-type', 'profile')

@section('canonical')
<link rel="canonical" href="{{ url('/entities/'.$entity->slug) }}">
@endsection

@section('og-description', $entity->getSeoDescriptionFormat())
@section('description', $entity->getSeoDescriptionFormat())

@section('og-image')
@if ($photo = $entity->getPrimaryPhoto()){{ Storage::disk('external')->url($photo->getStoragePath()) }}@endif
@endsection

@section('entity.json')
@include('entities.json-ld', ['entity' => $entity])
@endsection

@section('content')

{{-- the page counts its own view (resources/assets/js/count.js) --}}
<div data-count-view="{{ route('entities.view', $entity) }}" hidden></div>

<!-- Back Button -->
<div class="mb-6">
	<a href="{{ session('previous_url', URL::previous()) }}" class="inline-flex items-center gap-2 px-3 py-2 text-sm border rounded-lg hover:bg-accent transition-colors">
		<i class="bi bi-arrow-left"></i>
		<span>Back</span>
	</a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-6">
	
	<!-- Main Content -->
	<div class="xl:col-span-2 space-y-6">
		
		<!-- Header -->
		<div>
			<x-page-header record>
				<x-slot:title>{{ $entity->name }}</x-slot:title>
				<x-slot:actions>
					@if ($entity->hasAudioLinks())
						@include('player.launch-tw', ['query' => ['source' => 'entity', 'slug' => $entity->slug], 'mode' => 'play-now', 'label' => 'Play their music', 'variant' => 'icon'])
					@endif
					@include('posters.partials.link-tw', ['route' => 'posters.entity', 'params' => $entity])
					
					<div class="relative inline-block text-left">
						<button type="button"
                            id="entity-menu-button"
                            class="p-1 rounded-lg hover:bg-accent text-muted-foreground hover:text-foreground transition-colors"
                            title="Actions"
                            aria-label="Actions"
                            aria-haspopup="true"
                            aria-expanded="false">
							<i class="bi bi-three-dots text-xl" aria-hidden="true"></i>
						</button>

                        <div id="entity-actions-menu" class="hidden absolute right-0 mt-2 w-56 rounded-lg shadow-lg bg-card border border-border ring-1 ring-black ring-opacity-5 focus:outline-none z-50">
                            <div class="py-1" role="menu" aria-orientation="vertical" aria-labelledby="options-menu">
                                @if ($user && $user->can('update', $entity))
                                    <a href="{!! route('entities.edit', ['entity' => $entity->slug]) !!}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
                                        <i class="bi bi-pencil mr-2"></i>Edit
                                    </a>
                                    <a href="{{ route('entities.stats', $entity) }}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
                                        <i class="bi bi-graph-up mr-2"></i>View Stats
                                    </a>
                                    <a href="{{ url('events/related-to/'.$entity->slug) }}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
                                        <i class="bi bi-calendar-event mr-2"></i>Show Related Events
                                    </a>
                                    <form action="{!! route('entities.instagramPost', ['id' => $entity->id]) !!}" method="POST" class="block">
                                        @csrf
                                        <button type="submit" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors w-full text-left" role="menuitem">
                                            <i class="bi bi-instagram mr-2"></i>Post to Instagram
                                        </button>
                                    </form>
                                    <form action="{!! route('entities.instagramStoryPost', ['id' => $entity->id]) !!}" method="POST" class="block">
                                        @csrf
                                        <button type="submit" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors w-full text-left" role="menuitem">
                                            <i class="bi bi-instagram mr-2"></i>Post Story to Instagram
                                        </button>
                                    </form>
                                    @if ($user && $user->hasGroup('super_admin'))
                                    <a href="{!! route('entities.sendUpdateSummary', ['id' => $entity->id]) !!}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
                                        <i class="bi bi-envelope mr-2"></i>Send Update Summary
                                    </a>
                                    @endif
                                    <div class="border-t border-border my-1"></div>
                                    <form action="{!! route('entities.destroy', ['entity' => $entity->slug]) !!}" method="POST" class="block" data-confirm="You will not be able to recover this page!">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="w-full text-left px-4 py-2 text-sm text-destructive hover:bg-accent hover:text-destructive transition-colors" role="menuitem">
                                            <i class="bi bi-trash mr-2"></i>Delete
                                        </button>
                                    </form>
                                    <div class="border-t border-border my-1"></div>
                                @endif
                                <a href="{!! URL::route('entities.index') !!}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
                                    <i class="bi bi-list mr-2"></i>Return to list
                                </a>
                                @if (!$user || !$user->can('update', $entity))
                                <a href="{{ route('entities.claim.create', $entity) }}" rel="nofollow" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
                                    <i class="bi bi-patch-check mr-2"></i>Claim this page
                                </a>
                                @endif
                                <div class="border-t border-border my-1"></div>
                                <button type="button" id="refresh-embeds-btn" data-slug="{{ $entity->slug }}" class="w-full text-left block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
                                    <i class="bi bi-arrow-repeat mr-2"></i>Refresh Embeds
                                </button>
                            </div>
                        </div>
					</div>
				</x-slot:actions>
			</x-page-header>

			@if ($entity->entityStatus && $entity->entityStatus->name !== 'Active')
			<div class="mb-4">
				<span class="badge-tw badge-warning-tw inline-flex items-center px-3 py-1 rounded-lg text-sm">
					<i class="bi bi-exclamation-triangle mr-2"></i>
					{{ $entity->entityStatus->name }}
				</span>
			</div>
			@endif

			@if ($entity->short)
			<p class="text-xl text-muted-foreground">{{ $entity->short }}</p>
			@endif

			{{-- What it is and how many follow it, then what to do about it (#2510). --}}
			@php
				$followerCount = count($entity->follows);
				$following = $signedIn ? $entity->followedBy($user) : null;
				$website = $entity->primaryLink();
			@endphp
			<div class="mt-4 flex flex-wrap items-center gap-x-2 gap-y-1 text-base" data-entity-facts>
				@foreach ($entity->roles as $role)
				<a href="/entities/role/{{ $role->name }}" class="font-semibold underline-offset-2 hover:underline">{{ $role->name }}</a>@if (!$loop->last)<span class="text-muted-foreground">/</span>@endif
				@endforeach
				@if ($entity->entityType)
				@unless ($entity->roles->isEmpty())<span class="text-muted-foreground">•</span>@endunless
				<span class="text-muted-foreground">{{ $entity->entityType->name }}</span>
				@endif
				@if (!$entity->roles->isEmpty() || $entity->entityType)
				<span class="text-muted-foreground">•</span>
				@endif
				<span class="text-muted-foreground">{{ $followerCount }} {{ Str::plural('follower', $followerCount) }}</span>
			</div>

			<div class="mt-5 flex flex-wrap items-center gap-2" data-entity-actions>
				@if ($signedIn)
					@if ($following)
					<x-ui.button variant="outline" :href="route('entities.unfollow', ['id' => $entity->id])" data-method="post" title="You're following. Click to stop.">
						<i class="bi bi-star-fill text-warning" aria-hidden="true"></i> Following
					</x-ui.button>
					@else
					<x-ui.button variant="primary" :href="route('entities.follow', ['id' => $entity->id])" data-method="post">
						<i class="bi bi-star" aria-hidden="true"></i> Follow
					</x-ui.button>
					@endif
				@else
					{{-- signed out: sign in, then it is followed (#2578). Route::has guard: a stale
					     route cache just after a deploy left pending-action.start unregistered and
					     this page fataled (EVENTREPO-10E); fall back to plain sign-in until it resolves. --}}
					<x-ui.button variant="primary" :href="Route::has('pending-action.start') ? route('pending-action.start', ['action' => 'follow', 'type' => 'entity', 'id' => $entity->id]) : route('login')" rel="nofollow" title="Sign in to follow {{ $entity->name }}">
						<i class="bi bi-star" aria-hidden="true"></i> Follow
					</x-ui.button>
				@endif
				@if ($website)
				<x-ui.button variant="outline" :href="$website->url" target="_blank" rel="noopener noreferrer">
					<i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Website
				</x-ui.button>
				@endif
				<x-ui.button type="button" variant="ghost" data-share="{{ $entity->name }}">
					<i class="bi bi-share" aria-hidden="true"></i> Share
				</x-ui.button>
			</div>
		</div>

		@if (!empty($wrappedOffer))
			@include('wrapped.subject-link-tw', [
				'wrappedUrl' => $wrappedOffer['url'],
				'wrappedYear' => $wrappedOffer['year'],
				'wrappedName' => $wrappedOffer['name'],
				'wrappedNote' => $wrappedOffer['note'],
			])
		@endif

		{{-- The photo at its own shape, with no bars beside it (#2510). The description
		     stays below Upcoming Events, which lead this page on purpose. --}}
		@if ($photo = $entity->getPrimaryPhoto())
		<x-show-photo :photo="$photo" :alt="$entity->name" group="entity-main" />
		@endif

		<!-- Upcoming Events - Full Width -->
		<x-show-card class="mt-6" title="Upcoming Events" icon="bi-calendar-event">
			<x-slot:aside><x-card-view-switch class="ml-auto" /></x-slot:aside>

			{{-- Fragment caching: the event-card partial has per-user content (attend/edit
			     buttons), so it is only cached for guests — signed-in users (incl. editors)
			     always render live and see edits immediately. Keys fingerprint the event +
			     its rendered relations (see Event::cardFingerprint) so any edit busts them. --}}
			@if (isset($relatedEvents) && count($relatedEvents) > 0)
				<!-- Events Grid -->
				{{-- Columns follow the card count and this section's own width (sidebar or not):
				     one event fills the row, two split it, up to four columns. --}}
				<div class="event-grid-tw mb-6">
					@foreach ($relatedEvents as $event)
						@guest
							{!! Cache::remember('event-card-tw:'.$event->cardFingerprint(), now()->addHours(6), fn () => view('events.card-tw', ['event' => $event])->render()) !!}
						@else
							@include('events.card-tw', ['event' => $event])
						@endguest
					@endforeach
				</div>
			@else
				<x-empty-state icon="bi-calendar-x" compact>No upcoming events listed.</x-empty-state>
			@endif
		</x-show-card>

		<!-- Description -->
		@if ($entity->description)
		<div class="rounded-lg border border-border bg-card shadow">
			<div class="prose max-w-none p-6 break-words">
				{!! nl2br(e($entity->description)) !!}
			</div>
		</div>
		@endif

		<!-- Audio -->
		@if ($entity->entityType && $entity->entityType->name !== 'Space')
		{{-- event/series are nulled explicitly: the Upcoming Events @foreach above leaves
		     $event defined in this scope, and @include inherits it, so the partial would
		     otherwise render the last card's full event playlist instead of the entity's. --}}
		@include('embeds.playlist-tw', ['entity' => $entity, 'event' => null, 'series' => null, 'embeds' => $embeds ?? []])
		@endif

		<!-- Performs With / At (last two years, else all time), Recently Tagged -->
		@if ((!empty($performsWith) && $performsWith->isNotEmpty()) || (!empty($performsAt) && $performsAt->isNotEmpty()) || (!empty($recentlyTagged) && $recentlyTagged->isNotEmpty()))
		{{-- Full-width stacked cards, matching the Description box width --}}
		<div class="grid grid-cols-1 gap-6">

			@if (!empty($performsWith) && $performsWith->isNotEmpty())
			<x-show-card title="Performs With" icon="bi-people" :subtitle="$performsWithIsRecent ? 'Most often in the last two years' : 'Most often, all time'">
				<div class="flex flex-wrap gap-2">
					@foreach ($performsWith as $coPerformer)
						<x-entity-badge :entity="$coPerformer" />
					@endforeach
				</div>
			</x-show-card>
			@endif

			@if (!empty($performsAt) && $performsAt->isNotEmpty())
			<x-show-card title="Performs At" icon="bi-geo-alt" :subtitle="$performsAtIsRecent ? 'Most often in the last two years' : 'Most often, all time'">
				<div class="flex flex-wrap gap-2">
					@foreach ($performsAt as $venue)
						<x-entity-badge :entity="$venue" />
					@endforeach
				</div>
			</x-show-card>
			@endif

			@if (!empty($recentlyTagged) && $recentlyTagged->isNotEmpty())
			@php
				$ownTagIds = $entity->tags->pluck('id');
			@endphp
			<x-show-card title="Recently Tagged" icon="bi-tags" subtitle="Most common tags on events in the last two years">
				<div class="flex flex-wrap gap-2">
					@foreach ($recentlyTagged as $tag)
						<span class="inline-flex items-center gap-1">
							<x-tag-badge :tag="$tag" context="events" />
							<span class="text-xs text-muted-foreground" title="{{ $tag->frequency }} {{ Str::plural('event', (int) $tag->frequency) }}{{ $ownTagIds->contains($tag->id) ? ', also one of ' . $entity->name . '\'s own tags' : '' }}">
								{{ $tag->frequency }}@if ($ownTagIds->contains($tag->id))<i class="bi bi-check2 ml-0.5" aria-label="also one of {{ $entity->name }}'s own tags"></i>@endif
							</span>
						</span>
					@endforeach
				</div>
			</x-show-card>
			@endif

		</div>
		@endif
	</div>

	<!-- Sidebar -->
	<div class="space-y-6">

		<!-- Venue Facts -->
		@if ($entity->hasRole('Venue'))
		@include('entities.venue-facts-tw', ['entity' => $entity])
		@endif

		<!-- Entity Details Card: skipped when it would be an empty box. Roles, type and
		     followers are in the header. -->
		@php
			// a venue's social links are already in its Venue Facts card
			$hasSocial = !$entity->hasRole('Venue')
				&& ($entity->facebook_username || $entity->twitter_username || $entity->instagram_username);
		@endphp
		@if (!$entity->aliases->isEmpty() || !$entity->series->isEmpty() || !$entity->tags->isEmpty() || $hasSocial)
		<x-show-card class="space-y-4">

				<!-- Aliases -->
					@unless ($entity->aliases->isEmpty())
					<div class="text-sm">
						<span class="text-muted-foreground font-medium">Aliases:</span>
						<div class="flex flex-wrap gap-1.5 mt-1">
							@foreach ($entity->aliases as $alias)
							<a href="/entities/alias/{{ $alias->name }}" class="badge-tw badge-secondary-tw text-xs hover:bg-accent">
								{{ $alias->name }}
							</a>
							@endforeach
						</div>
					</div>
					@endunless

				<!-- Series -->
				@unless ($entity->series->isEmpty())
				<div class="space-y-2">
					<div class="text-sm font-medium text-muted-foreground">Series</div>
					<div class="flex flex-wrap gap-1.5">
						@foreach ($entity->series as $series)
						<a href="{{ route('series.show', [$series->slug]) }}"
							class="badge-tw badge-primary-tw text-xs hover:bg-primary/30 {{ $series->visibility->name == 'Cancelled' ? 'line-through opacity-50' : '' }}">
							{{ $series->name }}
						</a>
						@endforeach
					</div>
				</div>
				@endunless

				<!-- Tags -->
				@unless ($entity->tags->isEmpty())
				<div class="space-y-2">
					<div class="text-sm font-medium text-muted-foreground">Tags</div>
					<div class="flex flex-wrap gap-1.5">
						@foreach ($entity->tags as $tag)
							<x-tag-badge :tag="$tag" context="entities" />
						@endforeach
					</div>
				</div>
				@endunless

				<!-- Social links, each with its name: an icon alone doesn't say where it goes -->
				@if ($hasSocial)
				<div @class(['flex flex-wrap items-center gap-x-4 gap-y-2 text-sm', 'pt-4 border-t border-border' => !$entity->aliases->isEmpty() || !$entity->series->isEmpty() || !$entity->tags->isEmpty()])>
					@foreach (['facebook' => 'Facebook', 'twitter' => 'Twitter / X', 'instagram' => 'Instagram'] as $network => $label)
						@if ($handle = $entity->{$network.'_username'})
						<a href="https://{{ $network }}.com/{{ $handle }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 text-muted-foreground hover:text-foreground transition-colors">
							<i class="bi bi-{{ $network }}" aria-hidden="true"></i>
							<span>{{ $label }}</span>
						</a>
						@endif
					@endforeach
				</div>
				@endif
		</x-show-card>
		@endif

		@php
			$canEditEntity = $user && $user->can('update', $entity);
		@endphp

		<!-- Locations -->
		@if ($canEditEntity || !$entity->locations->isEmpty())
		<x-show-card title="Locations" icon="bi-geo-alt">
			@if ($entity->locations->isEmpty())
				<p class="text-sm text-muted-foreground">No locations yet.</p>
			@else
				<div class="space-y-4">
					@foreach ($entity->locations as $location)
					@if (isset($location->visibility) && ($location->visibility->name != 'Guarded' || ($location->visibility->name == 'Guarded' && $signedIn)))
					<div class="text-sm">
						<div class="font-medium text-muted-foreground mb-1">
							{{ isset($location->locationType) ? $location->locationType->name : '' }}
						</div>
						<div class="text-muted-foreground">
							{{ $location->address_one }}
							@if($location->neighborhood) {{ $location->neighborhood }} @endif
							<br>
							{{ $location->city }} {{ $location->state }} {{ $location->country }}
						</div>
						@if (isset($location->capacity) && $location->capacity !== 0)
						<div class="text-muted-foreground mt-1">
							<span class="font-medium">Capacity:</span> {{ $location->capacity }}
						</div>
						@endif
						<div class="mt-2 flex gap-2">
							@if ($location->safeMapUrl())
							<a href="{{ $location->safeMapUrl() }}"
								target="_blank"
								class="text-primary hover:text-primary/90 transition-colors"
								title="View on map">
								<i class="bi bi-geo-alt-fill"></i>
							</a>
							@endif
							@if ($signedIn && ($entity->isOwnedBy($user) || $user->hasGroup('super_admin')))
							<a href="{!! route('entities.locations.edit', ['entity' => $entity->slug, 'location' => $location->id]) !!}"
								class="text-muted-foreground hover:text-primary transition-colors"
								title="Edit location">
								<i class="bi bi-pencil"></i>
							</a>
							@endif
						</div>
					</div>
					@endif
					@endforeach
				</div>
			@endif
			@if ($canEditEntity)
			<div class="mt-4">
				<a href="{!! route('entities.locations.create', ['entity' => $entity->slug]) !!}"
					class="inline-flex items-center px-3 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors text-sm">
					<i class="bi bi-plus-lg mr-2"></i>
					Add Location
				</a>
			</div>
			@endif
		</x-show-card>
		@endif

		<!-- Contacts -->
		@php $contacts = $entity->contactsVisibleTo($user ?: null); @endphp
		@if ($canEditEntity || !$contacts->isEmpty())
		<x-show-card title="Contacts" icon="bi-person">
			@if ($contacts->isEmpty())
				<p class="text-sm text-muted-foreground">No contacts yet.</p>
			@else
				<div class="space-y-3">
					@foreach ($contacts as $contact)
					<div class="text-sm">
						<div class="font-medium text-muted-foreground">{{ $contact->name }}</div>
						@if ($canEditEntity && !$contact->isVisibleTo(null, $entity))
						<div class="text-xs text-muted-foreground"><i class="bi bi-lock mr-1"></i>{{ $contact->visibility->name ?? 'No visibility set' }}</div>
						@endif
						@if ($contact->email)
						<a href="mailto:{{ $contact->email }}" class="text-primary hover:text-primary/90">
							{{ $contact->email }}
						</a>
						@endif
						@if ($contact->phone)
						<div class="text-muted-foreground">{{ $contact->phone }}</div>
						@endif
						@if ($signedIn && $entity->isOwnedBy($user))
						<a href="{!! route('entities.contacts.edit', ['entity' => $entity->slug, 'contact' => $contact->id]) !!}"
							class="text-muted-foreground hover:text-primary transition-colors"
							title="Edit contact">
							<i class="bi bi-pencil"></i>
						</a>
						@endif
					</div>
					@endforeach
				</div>
			@endif
			@if ($canEditEntity)
			<div class="mt-4">
				<a href="{!! route('entities.contacts.create', ['entity' => $entity->slug]) !!}"
					class="inline-flex items-center px-3 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors text-sm">
					<i class="bi bi-plus-lg mr-2"></i>
					Add Contact
				</a>
			</div>
			@endif
		</x-show-card>
		@endif

		<!-- Links -->
		@if ($canEditEntity || !$entity->links->isEmpty())
		<x-show-card title="Links" icon="bi-link-45deg">
			@if ($entity->links->isEmpty())
				<p class="text-sm text-muted-foreground">No links yet.</p>
			@else
				<div class="space-y-2">
					@foreach ($entity->links as $link)
					<div class="flex items-center gap-2">
						{{-- only http(s) links become an href (#2220) --}}
						@if ($linkUrl = $link->safeUrl())
						<a href="{{ $linkUrl }}"
							target="_blank"
							class="text-primary hover:text-primary/90 text-sm break-all">
							{{ $link->text ?? $link->url }}
						</a>
						<i class="bi bi-box-arrow-up-right text-xs text-muted-foreground"></i>
						@else
						<span class="text-sm break-all">{{ $link->text ?? $link->url }}</span>
						@endif
						@if ($signedIn && $entity->isOwnedBy($user))
						<a href="{!! route('entities.links.edit', ['entity' => $entity->slug, 'link' => $link->id]) !!}"
							class="text-muted-foreground hover:text-primary transition-colors ml-auto"
							title="Edit link">
							<i class="bi bi-pencil"></i>
						</a>
						@endif
					</div>
					@endforeach
				</div>
			@endif
			@if ($canEditEntity)
			<div class="mt-4">
				<a href="{!! route('entities.links.create', ['entity' => $entity->slug]) !!}"
					class="inline-flex items-center px-3 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors text-sm">
					<i class="bi bi-plus-lg mr-2"></i>
					Add Link
				</a>
			</div>
			@endif
		</x-show-card>
		@endif

		<!-- Photos Section -->
		@include('partials.photo-gallery-tw', ['event'=> null,'series'=>null,'entity' => $entity, 'lightboxGroup' => 'entity-gallery'])

		<!-- Photo Upload -->
		@if ($user && $user->can('update', $entity))
		<x-show-card>
			<form action="/entities/{{ $entity->id }}/photos" class="dropzone border-2 border-dashed border-muted-foreground/40 rounded-lg p-4 text-center cursor-pointer hover:border-muted-foreground/60 transition-colors" id="myDropzone" method="POST">
				<input type="hidden" name="_token" value="{{ csrf_token() }}">
			</form>
		</x-show-card>
		@endif
	</div>
</div>

<!-- Past Events - Full Width -->
@if (isset($pastEvents) && $pastEvents->count() > 0)
{{-- Fragment caching: the past-events grid has no per-user content, so it is
     cached for everyone. Key fingerprints the event + its rendered relations
     (see Event::cardFingerprint) so any edit busts it. --}}
<div class="mt-6 mb-6 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-6">
	{!! Cache::remember('past-events-grid:'.(auth()->user()?->isAdmin() ? 'admin:' : '').$entity->id.':'.($entity->updated_at?->getTimestamp() ?? '0').':'.md5($pastEvents->map->cardFingerprint()->implode('|')), now()->addHours(6), fn () => view('events.past-events-grid-card-tw', ['pastEvents' => $pastEvents, 'entity' => $entity])->render()) !!}
</div>
@endif

@stop

@section('scripts.footer')

@if ($user && $user->can('update', $entity))
<script>
$(document).ready(function(){
	// Wait for Dropzone to be available
	var attempts = 0;
	var maxAttempts = 50; // 5 seconds max

	function initDropzone() {
		attempts++;

		if (typeof window.Dropzone === 'undefined') {
			if (attempts >= maxAttempts) {
				console.error('Dropzone failed to load after ' + (maxAttempts * 100) + 'ms');
				console.log('Checking what is available:', {
					hasWindow: typeof window !== 'undefined',
					hasDropzone: typeof window.Dropzone,
					hasSwal: typeof window.Swal,
					appJsLoaded: typeof window.Visibility
				});
				return;
			}
			console.log('Waiting for Dropzone to load... (attempt ' + attempts + ')');
			setTimeout(initDropzone, 100);
			return;
		}

		console.log('Dropzone loaded successfully!');
		window.Dropzone.autoDiscover = false;
		var myDropzone = new window.Dropzone('#myDropzone', {
			dictDefaultMessage: "Add a picture (Max size 5MB)"
		});

		$('div.dz-default.dz-message').css({'color': '#9ca3af', 'opacity': 1, 'background-image': 'none'});

		myDropzone.options.addPhotosForm = {
		maxFilesize: 5,
		accept: ['.jpg','.png','.gif'],
        dictDefaultMessage: "Drop a file here to add a picture",
		init: function () {
				myDropzone.on("success", function (file) {
	                location.reload();
	            });
	            myDropzone.on("successmultiple", function (file) {
	                location.reload();
	            });
				myDropzone.on("error", function (file, message) {
					console.log(message)
					Swal.fire({
						title: "Error",
						text: "Error: "+message.message,
						icon: "error",
						confirmButtonColor: "#6366f1",
						confirmButtonText: "Ok",
				}).then(result => {
					location.reload();
					});
				});
	        },
		success: console.log('Upload successful')
	};

		myDropzone.options.addPhotosForm.init();
	}

	// Start trying to initialize Dropzone
	window.loadLibrary('Dropzone').then(initDropzone);
})
</script>
@endif

<script>
    onPage(function (signal) {
        const menuButton = document.getElementById('entity-menu-button');
        const menu = document.getElementById('entity-actions-menu');

        if (menuButton && menu) {
            menuButton.addEventListener('click', function(e) {
                e.stopPropagation();
                const isHidden = menu.classList.toggle('hidden');
                menuButton.setAttribute('aria-expanded', String(!isHidden));
            });

            document.addEventListener('click', function(e) {
                if (!menu.contains(e.target) && !menuButton.contains(e.target)) {
                    menu.classList.add('hidden');
                    menuButton.setAttribute('aria-expanded', 'false');
                }
            }, { signal });
        }

        // Invalidate embed cache when returning from a save
        @if(session('flash_message') && session('flash_message.level') === 'success')
        if (typeof EmbedLoader !== 'undefined') {
            EmbedLoader.invalidateCache('entities', '{{ $entity->slug }}');
        }
        @endif

        // Refresh embeds button handler
        const refreshEmbedsBtn = document.getElementById('refresh-embeds-btn');
        if (refreshEmbedsBtn) {
            refreshEmbedsBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const slug = this.dataset.slug;
                const btn = this;
                const originalText = btn.innerHTML;
                
                // Update button to show loading state
                btn.innerHTML = '<i class="bi bi-arrow-repeat mr-2 animate-spin"></i>Refreshing...';
                btn.disabled = true;
                
                // Close the dropdown menu
                if (menu) {
                    menu.classList.add('hidden');
                }

                if (typeof EmbedLoader !== 'undefined' && slug) {
                    // Clear the cache and reload
                    EmbedLoader.refresh('entities', slug).then(function(data) {
                        // Find the playlist container and update it
                        var playlistEl = document.querySelector('.playlist-id[data-resource-type="entities"]');
                        if (playlistEl && data && data.embeds && data.embeds.length > 0) {
                            var html = '<div class="space-y-4">';
                            data.embeds.forEach(function(embed) {
                                html += '<div class="rounded-lg overflow-hidden">' + embed + '</div>';
                            });
                            html += '</div>';
                            playlistEl.innerHTML = html;
                        }
                        
                        // Show success message
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                title: 'Embeds Refreshed',
                                text: 'The embed cache has been cleared and reloaded.',
                                icon: 'success',
                                timer: 2000,
                                showConfirmButton: false
                            });
                        }
                        
                        // Restore button
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }).catch(function(error) {
                        console.error('Error refreshing embeds:', error);
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                title: 'Error',
                                text: 'Failed to refresh embeds. Please try again.',
                                icon: 'error'
                            });
                        }
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    });
                } else {
                    console.warn('EmbedLoader not available or slug missing');
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }
            });
        }
    });
</script>

@stop
