@extends('layouts.app-tw')

{{-- the id-based URL also resolves; the slug route is the canonical one --}}
@section('canonical')
<link rel="canonical" href="{{ \App\Services\SeoMeta::canonicalFor('/series/'.strtolower($series->slug)) }}">
@endsection

@section('title', $series->getSeoTitleFormat())
@section('og-description', $series->short)

@section('og-image')
@if ($photo = $series->getPrimaryPhoto()){{ Storage::disk('external')->url($photo->getStoragePath()) }}@endif
@endsection

@section('page.json')
@include('series.json-ld')
@endsection

@section('content')

<!-- Back Button -->
<div class="mb-6">
	<a href="{{ session('previous_url', URL::previous()) }}" class="inline-flex items-center gap-2 px-3 py-2 text-sm border rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors">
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
				<x-slot:title>{{ $series->name }}</x-slot:title>
				<x-slot:actions>
					@if ($playerAvailable ?? false)
						@include('player.launch-tw', ['query' => ['source' => 'series', 'id' => $series->id], 'mode' => 'enqueue', 'label' => 'Add to player', 'variant' => 'icon'])
					@endif
					@include('posters.partials.link-tw', ['route' => 'posters.series', 'params' => $series])

					<div class="relative inline-block text-left">
						<button type="button"
							id="series-menu-button"
							class="p-1 rounded-lg hover:bg-accent text-muted-foreground hover:text-foreground transition-colors"
							title="Actions">
							<i class="bi bi-three-dots text-xl"></i>
						</button>

						<div id="series-actions-menu" class="hidden absolute right-0 mt-2 w-56 rounded-lg shadow-lg bg-card border border-border ring-1 ring-black ring-opacity-5 focus:outline-none z-50">
							<div class="py-1" role="menu" aria-orientation="vertical">
								@if ($user && (Auth::user()->id == $series?->user?->id || $user->id == Config::get('app.superuser')))
									<a href="{{ route('series.edit', $series) }}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
										<i class="bi bi-pencil mr-2"></i>Edit Series
									</a>
									<a href="{{ route('series.createOccurrence', ['id' => $series->id]) }}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
										<i class="bi bi-plus-circle mr-2"></i>Add Occurrence
									</a>
									<div class="border-t border-border my-1"></div>
								@endif
								<a href="{{ URL::route('series.index') }}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
									<i class="bi bi-list mr-2"></i>Return to list
								</a>
							</div>
						</div>
					</div>
				</x-slot:actions>
			</x-page-header>

			@if ($series->cancelled_at != NULL)
			<div class="mb-4">
				<span class="badge-tw badge-warning-tw inline-flex items-center px-3 py-1 rounded-lg text-sm">
					<i class="bi bi-exclamation-triangle mr-2"></i>
					Cancelled on {{ $series->cancelled_at->format('l M jS Y') }}
				</span>
			</div>
			@endif

			@if ($series->short)
			<p class="text-xl text-muted-foreground">{{ $series->short }}</p>
			@endif

			{{-- How often, when next and where, then what to do about it (#2510). --}}
			@php $hasSchedule = $series->occurrenceType->name != 'No Schedule'; @endphp
			<div class="mt-4 space-y-2 text-base" data-series-facts>
				<div class="flex items-start gap-3">
					<i class="bi bi-arrow-repeat mt-1 text-muted-foreground" aria-hidden="true"></i>
					<div>
						<span class="font-semibold">{{ $series->occurrenceType->name }}</span>
						@if ($series->occurrence_repeat)
						<span>{{ $series->occurrence_repeat }}</span>
						@endif
						@if ($hasSchedule && $series->start_at)
						<span class="text-muted-foreground">
							<span class="mx-1">•</span>{{ $series->start_at->format('g:i A') }}@if ($series->end_at) – {{ $series->end_at->format('g:i A') }}@endif
						</span>
						@endif
					</div>
				</div>

				@if ($hasSchedule)
					@if ($nextEvent = $series->nextPublicEvent())
					<div class="flex items-start gap-3">
						<i class="bi bi-calendar-event mt-1 text-muted-foreground" aria-hidden="true"></i>
						<div>
							Next:
							<a href="{{ route('events.show', ['event' => $nextEvent->id]) }}" class="font-semibold underline-offset-2 hover:underline">{{ $nextEvent->start_at->format('l, F jS Y') }}</a>
						</div>
					</div>
					@elseif ($series->cancelled_at == NULL && ($nextDate = $series->cycleFromFoundedAt()))
					<div class="flex items-start gap-3">
						<i class="bi bi-calendar-event mt-1 text-muted-foreground" aria-hidden="true"></i>
						<div>
							Next: <span class="font-semibold">{{ $nextDate->format('l, F jS Y') }}</span>
							<span class="text-sm text-muted-foreground">(not listed yet)</span>
						</div>
					</div>
					@endif
				@endif

				@if ($series->venue)
				<div class="flex items-start gap-3">
					<i class="bi bi-geo-alt mt-1 text-muted-foreground" aria-hidden="true"></i>
					<div>
						<a href="/entities/{{ $series->venue->slug }}" class="font-semibold underline-offset-2 hover:underline">{{ $series->venue->name }}</a>
						@if ($series->venue->getPrimaryLocationAddress() != "")
						<span class="ml-2 text-sm text-muted-foreground">{{ $series->venue->getPrimaryLocationAddress() }}</span>
						@endif
					</div>
				</div>
				@elseif ($series->venueLabel())
				<div class="flex items-start gap-3">
					<i class="bi bi-geo-alt mt-1 text-muted-foreground" aria-hidden="true"></i>
					<span class="font-semibold">{{ $series->venueLabel() }}</span>
				</div>
				@endif
			</div>

			@php
				$following = $signedIn ? $series->followedBy($user) : null;
				$ticket = $series->ticket_link ? $series->getTicketTrackingLink() : null;
			@endphp
			{{-- One filled button: Follow until it is answered, then tickets. --}}
			<div class="mt-5 flex flex-wrap items-center gap-2" data-series-actions>
				@if ($signedIn)
					@if ($following)
					<x-ui.button variant="outline" :href="route('series.unfollow', ['id' => $series->id])" data-method="post" title="You're following. Click to stop.">
						<i class="bi bi-star-fill text-primary" aria-hidden="true"></i> Following
					</x-ui.button>
					@else
					<x-ui.button variant="primary" :href="route('series.follow', ['id' => $series->id])" data-method="post">
						<i class="bi bi-star" aria-hidden="true"></i> Follow
					</x-ui.button>
					@endif
				@else
					{{-- signed out: sign in, then it is followed (#2578). Route::has guard: a stale
					     route cache just after a deploy left pending-action.start unregistered and
					     this page fataled (EVENTREPO-10E); fall back to plain sign-in until it resolves. --}}
					<x-ui.button variant="primary" :href="Route::has('pending-action.start') ? route('pending-action.start', ['action' => 'follow', 'type' => 'series', 'id' => $series->id]) : route('login')" rel="nofollow" title="Sign in to follow {{ $series->name }}">
						<i class="bi bi-star" aria-hidden="true"></i> Follow
					</x-ui.button>
				@endif
				@if ($ticket)
				<x-ui.button :variant="$following ? 'primary' : 'outline'" :href="$ticket" target="_blank" rel="noopener noreferrer">
					<i class="bi bi-ticket-perforated" aria-hidden="true"></i> Tickets
				</x-ui.button>
				@endif
				@if ($link = $series->primary_link)
				<x-ui.button variant="ghost" :href="$link" target="_blank" rel="noopener noreferrer">
					<i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Series link
				</x-ui.button>
				@endif
				<x-ui.button type="button" variant="ghost" data-share="{{ $series->name }}">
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

		{{-- The image at its own shape, with the description beside it where there is
		     room; under it for a wide photo or on a phone (#2510). --}}
		@php $photo = $series->getPrimaryPhoto(); @endphp
		@if ($photo || $series->description)
		<div class="flex flex-wrap items-start gap-6">
			@if ($photo)
			<x-show-photo :photo="$photo" :alt="$series->name" group="series-main" class="shrink-0" />
			@endif

			@if ($series->description)
			<div class="flex-1 min-w-[min(100%,16rem)] rounded-lg border border-border bg-card shadow">
				<div class="prose dark:prose-invert max-w-none p-6 space-y-4 break-words">
					{!! nl2br(e($series->description)) !!}
				</div>
			</div>
			@endif
		</div>
		@endif

		<!-- Threads Section -->
		@if ($threads)
			@php
				$thread = $threads->first()
			@endphp
			@if (isset($thread) && count($threads) > 0)
				<div class="rounded-lg border border-border bg-card shadow">
					{{-- the heading of the other cards, over a list that runs edge to edge --}}
					<div class="flex items-center justify-between px-6 py-4 border-b border-border">
						<h2 class="text-xl font-semibold flex items-center gap-2">
							<i class="bi bi-chat-dots" aria-hidden="true"></i>
							Latest Thread
						</h2>
						<a href="{{ route('threads.series', ['tag' => strtolower($series->slug)]) }}"
						   class="text-sm text-muted-foreground hover:text-foreground underline-offset-2 hover:underline">
							{{ count($threads) }} {{ Str::plural('thread', count($threads)) }}
						</a>
					</div>

					<div class="p-6">
						@include('threads.briefFirst-tw', ['thread' => $thread])
						@include('posts.briefList-tw', ['thread' => $thread, 'posts' => $thread->posts])

						<div class="mt-6 pt-6 border-t border-border">
							@if ($thread->is_locked)
								<p class="text-center text-muted-foreground">This thread has been locked.</p>
							@else
								@if ($signedIn)
									<div class="mb-3">
										<span class="text-sm text-muted-foreground">
											Add new post as <strong class="text-foreground">{{ $user->name }}</strong>
										</span>
									</div>
									<form method="POST" action="{{ $thread->path().'/posts' }}" class="space-y-3">
										@csrf
										<x-ui.textarea
											name="body"
											id="body"
											placeholder="Have something to say?"
											rows="5"
										/>
										<x-ui.button type="submit" variant="default">
											Post
										</x-ui.button>
									</form>
								@else
									<p class="text-center text-muted-foreground">
										Please <a href="{{ url('/login') }}" class="text-primary hover:underline">sign in</a> to participate in this discussion.
									</p>
								@endif
							@endif
						</div>
					</div>
				</div>
			@endif
		@endif
	</div>

	<!-- Sidebar -->
	<div class="lg:col-span-1 space-y-6">

		<!-- Series Details Card: skipped when it would be an empty box -->
		@php
			$hasSocial = $series->facebook_username || $series->twitter_username || $series->instagram_username;
			$isAdmin = $signedIn && $user->hasGroup('super_admin');
		@endphp
		@if ($series->founded_at || $series->eventType || $series->promoterLabel() || $hasSocial || $isAdmin
			|| !$series->entities->isEmpty() || !$series->tags->isEmpty() || $series->user?->name)
		<x-show-card class="space-y-4">

				<!-- Founded, type, promoter -->
				<div class="space-y-2">
					@if ($series->founded_at)
					<p class="text-sm text-muted-foreground">Founded {{ $series->founded_at->format('l F jS Y') }}</p>
					@endif

					<!-- Event Type -->
					@if ($series->eventType)
						<div class="text-sm">
							<a href="/events/type/{{ $series->eventType->slug }}" class="text-gray-500 dark:text-gray-400 font-bold hover:text-gray-900 dark:hover:text-gray-100">
								{{ $series->eventType->name }}
							</a>
							<span class="mx-1 text-muted-foreground">series</span>
						</div>
					@endif

					<!-- Promoter -->
					@if ($series->promoter)
						<div class="flex items-center text-sm text-muted-foreground">
							<i class="bi bi-megaphone mr-2 h-4 w-4"></i>
							<a href="/entities/{{ $series->promoter->slug }}" class="hover:text-gray-900 dark:hover:text-gray-100 transition-colors underline-offset-2 hover:underline">
								{{ $series->promoter->name }}
							</a>
						</div>
					@elseif ($series->promoterLabel())
						<div class="flex items-center text-sm text-muted-foreground">
							<i class="bi bi-megaphone mr-2 h-4 w-4"></i>
							<span>{{ $series->promoterLabel() }}</span>
						</div>
					@endif

				</div>

				@if ($hasSocial)
				<!-- Social links, each with its name: an icon alone doesn't say where it goes -->
				<div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm border-t border-border pt-4">
					@foreach (['facebook' => 'Facebook', 'twitter' => 'Twitter', 'instagram' => 'Instagram'] as $network => $label)
						@if ($handle = $series->{$network.'_username'})
						<a href="https://{{ $network }}.com/{{ $handle }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 text-muted-foreground hover:text-foreground transition-colors">
							<i class="bi bi-{{ $network }}" aria-hidden="true"></i>
							<span>{{ $label }}</span>
						</a>
						@endif
					@endforeach
				</div>
				@endif

				<!-- Follower Count (Admin only) -->
				@if ($isAdmin)
					<div class="flex items-center text-sm text-muted-foreground border-t border-border pt-4">
						<i class="bi bi-star mr-2 h-4 w-4"></i>
						<span>{{ count($series->followers()) }} {{ Str::plural('follower', count($series->followers())) }}</span>
					</div>
				@endif

				<!-- Related Entities -->
				@unless ($series->entities->isEmpty())
				<div class="flex flex-wrap gap-2 border-t border-border pt-4">
					@foreach ($series->entities as $entity)
						<x-entity-badge :entity="$entity" context="series" />
					@endforeach
				</div>
				@endunless

				<!-- Tags -->
				@unless ($series->tags->isEmpty())
				<div class="flex flex-wrap gap-2">
					@foreach ($series->tags as $tag)
						<x-tag-badge :tag="$tag" context="series" />
					@endforeach
				</div>
				@endunless

				<!-- Creator -->
				@if ($series->user?->name)
				<div class="text-xs text-muted-foreground pt-4 border-t border-border">
					Added by {{ $series->user->name }}
				</div>
				@endif
		</x-show-card>
		@endif

		<!-- Photo Upload -->
		@if ($user && $user->can('update', $series))
		<x-show-card>
			<form action="/series/{{ $series->id }}/photos" class="dropzone border-2 border-dashed border-muted-foreground/40 rounded-lg p-4 text-center cursor-pointer hover:border-muted-foreground/60 transition-colors" id="myDropzone" method="POST">
				<input type="hidden" name="_token" value="{{ csrf_token() }}">
			</form>
		</x-show-card>
		@endif

		<!-- Photos Section -->
		@include('partials.photo-gallery-tw', ['series' => $series, 'entity' => null, 'event' => null, 'lightboxGroup' => 'series-gallery'])

		<!-- Audio Section -->
		@include('embeds.playlist-tw', ['series' => $series, 'event' => null, 'entity' => null])
	</div>
</div>

<!-- Lineup - Full Width -->
@if (isset($lineupEntities) && $lineupEntities->isNotEmpty())
<x-show-card class="mt-6" title="Lineup" icon="bi-people">
	<div class="flex flex-wrap gap-2">
		@foreach ($lineupEntities as $lineupEntity)
			<x-entity-badge :entity="$lineupEntity" />
		@endforeach
	</div>
</x-show-card>
@endif

<!-- Schedule - Full Width -->
@if (isset($upcomingEvents) && $upcomingEvents->isNotEmpty())
<x-show-card id="series-schedule" class="mt-6" :title="$series->name.($festivalYear ? ' '.$festivalYear : '').' Schedule'" icon="bi-calendar-week">
	{{-- Same event cards as an entity's Upcoming Events, cached for guests only
	     (the card has per-user attend/edit buttons). This section is full-width,
	     so it uses the archive grid's column counts below. --}}
	<div class="event-grid-tw">
		@foreach ($upcomingEvents as $event)
			@guest
				{!! Cache::remember('event-card-tw:'.$event->cardFingerprint(), now()->addHours(6), fn () => view('events.card-tw', ['event' => $event, 'series' => null, 'entity' => null])->render()) !!}
			@else
				@include('events.card-tw', ['event' => $event, 'series' => null, 'entity' => null])
			@endguest
		@endforeach
	</div>
</x-show-card>
@endif

<!-- Events - Full Width -->
<x-show-card id="series-archive" class="mt-6" title="Past Events & Archive" icon="bi-calendar-event">
	<x-slot:aside>
		@if (isset($events))
		<span class="text-sm font-normal text-muted-foreground ml-2">({{ $events->total() }})</span>
		@endif
		<x-card-view-switch class="ml-auto" />
	</x-slot:aside>
	
	@if (isset($events) && count($events) > 0)
		<!-- Pagination (top) -->
		@if ($events->hasPages())
		<div class="flex justify-center mb-6">
			{!! $events->onEachSide(2)->links('vendor.pagination.tailwind') !!}
		</div>
		@endif

		<!-- Events Grid -->
		<div class="event-grid-tw mb-6">
			@foreach ($events as $event)
				@include('events.card-tw', ['event' => $event, 'series' =>null, 'entity' => null])
			@endforeach
		</div>
		
		<!-- Pagination (bottom) -->
		@if ($events->hasPages())
		<div class="flex justify-center">
			{!! $events->onEachSide(2)->links('vendor.pagination.tailwind') !!}
		</div>
		@endif
	@else
		<x-empty-state icon="bi-calendar-x">No past events for this series.</x-empty-state>
	@endif
</x-show-card>

@stop


@section('scripts.footer')

@if ($user && $user->can('update', $series))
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

<script type="text/javascript">
    // Series actions dropdown toggle
    document.addEventListener('DOMContentLoaded', function() {
        const menuButton = document.getElementById('series-menu-button');
        const menu = document.getElementById('series-actions-menu');

        if (menuButton && menu) {
            menuButton.addEventListener('click', function(e) {
                e.stopPropagation();
                menu.classList.toggle('hidden');
            });

            document.addEventListener('click', function(e) {
                if (!menu.contains(e.target) && !menuButton.contains(e.target)) {
                    menu.classList.add('hidden');
                }
            });
        }

        // Invalidate embed cache when returning from a save
        @if(session('flash_message') && session('flash_message.level') === 'success')
        if (typeof EmbedLoader !== 'undefined') {
            EmbedLoader.invalidateCache('series', '{{ $series->slug }}');
        }
        @endif
    });
</script>

@stop
