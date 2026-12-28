@extends('layouts.app-tw')

{{-- the id-based URL also resolves; the slug route is the canonical one --}}
@section('canonical')
<link rel="canonical" href="{{ \App\Services\SeoMeta::canonicalFor('/events/'.$event->slug) }}">
@endsection

@section('google.event.json')
@if (config('app.spider_blacklist') !== null && $event->venueLabel() !== null)
@if (strtolower($event->venueLabel()) !== strtolower(config('app.spider_blacklist')))
@include('events.google-event-json')
@endif
@else
@include('events.google-event-json')
@endif
@endsection

@section('title', $event->getDateLastTitleFormat())
@section('og-description', $event->short)
@section('description', $event->short)

@section('og-image')
@if ($photo = $event->getPrimaryPhoto()){{ Storage::disk('external')->url($photo->getStoragePath()) }}@endif
@endsection

@section('content')

<!-- Back Button -->
<div class="mb-6">
	<a href="{{ session('previous_url', URL::previous()) }}" class="inline-flex items-center gap-2 px-3 py-2 text-sm border rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors">
		<i class="bi bi-arrow-left"></i>
		<span>Back</span>
	</a>
</div>

@if (!empty($followOffer))
@include('events.follow-offer-tw')
@endif

<div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-6">
	
	<!-- Main Content -->
	<div class="xl:col-span-2 space-y-6">
		
		<!-- Header -->
		<div>
			<x-page-header record>
				<x-slot:title>{{ $event->name }}</x-slot:title>
				<x-slot:actions>
								@if ($event->hasMusic())
									@include('player.launch-tw', ['query' => ['source' => 'event', 'id' => $event->id], 'mode' => 'play-now', 'label' => 'Play this event', 'variant' => 'icon'])
								@endif
								@include('posters.partials.link-tw', ['route' => 'posters.events', 'params' => ['ids' => $event->id]])
								
								<div class="relative inline-block text-left">
									<button type="button"
										id="event-menu-button"
										class="p-1 rounded-lg hover:bg-accent text-muted-foreground hover:text-foreground transition-colors"
										title="Actions">
										<i class="bi bi-three-dots text-xl"></i>
									</button>

									<div id="event-actions-menu" class="hidden absolute right-0 mt-2 w-56 rounded-lg shadow-lg bg-card border border-border ring-1 ring-black ring-opacity-5 focus:outline-none z-50">
										<div class="py-1" role="menu" aria-orientation="vertical">
											@if ($user && $user->can('update', $event))
												<a href="{!! route('events.edit', ['event' => $event->id]) !!}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
													<i class="bi bi-pencil mr-2"></i>Edit Event
												</a>
												<a href="{!! route('events.duplicate', ['id' => $event->id]) !!}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem" title="Create a new event based on this event.">
													<i class="bi bi-files mr-2"></i>Duplicate Event
												</a>
												<a href="{!! route('events.createSeries', ['id' => $event->id]) !!}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
													<i class="bi bi-collection mr-2"></i>Create Series from Event
												</a>
												<form action="{!! route('events.instagramPost', ['id' => $event->id]) !!}" method="POST" class="block" data-ajax-action>
													@csrf
													<button type="submit" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors w-full text-left" role="menuitem">
														<i class="bi bi-instagram mr-2"></i>Post to Instagram
													</button>
												</form>
												@if ($user->hasGroup('super_admin'))
													<form action="{!! route('events.instagramStoryPost', ['id' => $event->id]) !!}" method="POST" class="block" data-ajax-action>
														@csrf
														<button type="submit" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors w-full text-left" role="menuitem">
															<i class="bi bi-instagram mr-2"></i>Post to Instagram Story
														</button>
													</form>
												@endif

												<div class="border-t border-border my-1"></div>
												<form action="{!! route('events.destroy', ['event' => $event->id]) !!}" method="POST" class="block" data-confirm="You will not be able to recover this event!">
													@csrf
													@method('DELETE')
													<button type="submit" class="w-full text-left px-4 py-2 text-sm text-destructive hover:bg-accent hover:text-destructive transition-colors" role="menuitem">
														<i class="bi bi-trash mr-2"></i>Delete Event
													</button>
												</form>
												<div class="border-t border-border my-1"></div>
											@endif
											{{-- Outside the creator/super_admin block above: posting to Discord is
												 an admin action, not an ownership one. POST, not a link — it leaves
												 the server. --}}
											@can('admin')
												<form action="{!! route('events.discordPost', ['id' => $event->id]) !!}" method="POST" class="block">
													@csrf
													<button type="submit" class="w-full text-left px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
														<i class="bi bi-discord mr-2"></i>Post to Discord
													</button>
												</form>
												<div class="border-t border-border my-1"></div>
											@endcan
											@if ($signedIn)
												<a href="{!! route('events.createThread', ['id' => $event->id]) !!}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
													<i class="bi bi-chat-left-text mr-2"></i>Create Thread
												</a>
											@endif
											<a href="{!! URL::route('events.index') !!}" class="block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
												<i class="bi bi-list mr-2"></i>Return to list
											</a>												<div class="border-t border-border my-1"></div>
												<button type="button" id="refresh-embeds-btn" data-slug="{{ $event->slug }}" class="w-full text-left block px-4 py-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground transition-colors" role="menuitem">
													<i class="bi bi-arrow-repeat mr-2"></i>Refresh Embeds
												</button>										</div>
									</div>
								</div>
				</x-slot:actions>
			</x-page-header>

						@if ($event->visibility->name !== 'Public')
						<div class="mb-4">
							<span class="badge-tw badge-warning-tw inline-flex items-center px-3 py-1 rounded-lg text-sm">
								<i class="bi bi-exclamation-triangle mr-2"></i>
								{{ $event->visibility->name }}
								@if ($event->visibility->name == 'Cancelled' && $event->cancelled_at)
								on {{ $event->cancelled_at->format('l M jS Y') }}
								@endif
							</span>
						</div>
						@endif

						@if ($event->do_not_repost)
						<div class="mb-4 flex items-start gap-3 p-4 bg-warning/10 border border-warning/50 rounded-lg" role="note" data-do-not-repost>
							<i class="bi bi-megaphone mt-0.5 text-warning" aria-hidden="true"></i>
							<div>
								<p class="font-semibold">Do not repost on socials</p>
								<p class="text-sm text-muted-foreground">Please don't post this event on social media.</p>
							</div>
						</div>
						@endif

						@if ($event->short)
						<p class="text-xl text-muted-foreground">{{ $event->short }}</p>
						@endif
					{{-- When, where, who can come and what it costs, then what to do about it:
					     the first things a visitor looks for (#2510). --}}
					<div class="mt-4 space-y-2 text-base" data-event-facts>
						<div class="flex items-start gap-3">
							<i class="bi bi-calendar-event mt-1 text-muted-foreground" aria-hidden="true"></i>
							<div>
								@if ($event->isAllDay())
								{{-- days and no times: a festival, an exhibition (#2531) --}}
								<span class="font-semibold">{{ $event->start_at->format('l, F jS Y') }}@unless ($event->end_at->isSameDay($event->start_at)) – {{ $event->end_at->format('l, F jS Y') }}@endunless</span>
								@else
								<span class="font-semibold">{{ $event->start_at->format('l, F jS Y') }}</span>
								{{-- on its own line on a phone, so the row doesn't break mid-phrase --}}
								<span class="block sm:inline text-muted-foreground">
									<span class="hidden sm:inline mx-1">•</span>
									@if ($event->door_at && $event->door_at->format('g:i A') !== $event->start_at->format('g:i A'))
									Doors {{ $event->door_at->format('g:i A') }}<span class="mx-1">•</span>
									@endif
									Show {{ $event->start_at->format('g:i A') }}
								</span>
								@endif
							</div>
						</div>

						@include('events.showtimes-tw', ['event' => $event])

						@if ($event->venue)
						<div class="flex items-start gap-3">
							<i class="bi bi-geo-alt mt-1 text-muted-foreground" aria-hidden="true"></i>
							<div>
								<a href="/entities/{{ $event->venue->slug }}" class="font-semibold underline-offset-2 hover:underline">{{ $event->venue->name }}</a>
								@if ($map = $event->venue->getPrimaryLocationMap())
								<a href="{{ $map }}" target="_blank" rel="noopener noreferrer" class="ml-2 text-sm text-muted-foreground hover:text-foreground underline-offset-2 hover:underline">
									<i class="bi bi-map" aria-hidden="true"></i> Map
								</a>
								@endif
							</div>
						</div>
						@elseif ($event->venueLabel())
						<div class="flex items-start gap-3">
							<i class="bi bi-geo-alt mt-1 text-muted-foreground" aria-hidden="true"></i>
							<span class="font-semibold">{{ $event->venueLabel() }}</span>
						</div>
						@endif

						@if (isset($event->min_age) || isset($event->presale_price) || isset($event->door_price))
						<div class="flex items-start gap-3">
							<i class="bi bi-ticket-perforated mt-1 text-muted-foreground" aria-hidden="true"></i>
							{{-- each fact apart from the next: "All Ages" ran into "Door: $10" --}}
							<div class="flex flex-wrap items-center gap-x-2 gap-y-1">
								@php $costFacts = 0; @endphp
								@if (isset($event->min_age))
								@php $costFacts++; @endphp
								<span>{{ $event->age_format }}</span>
								@endif
								@if (isset($event->presale_price))
								@if ($costFacts++)<span class="text-muted-foreground" aria-hidden="true">•</span>@endif
								<span class="text-success">Presale: {{ $event->presalePriceLabel() }}</span>
								@endif
								@if (isset($event->door_price))
								@if ($costFacts++)<span class="text-muted-foreground" aria-hidden="true">•</span>@endif
								<span>Door: {{ $event->doorPriceLabel() }}</span>
								@endif
							</div>
						</div>
						@endif
					</div>

					@php
						$attending = $signedIn ? $event->getEventResponse($user) : null;
						$ticket = $event->getTicketTrackingLink();
					@endphp
					{{-- One filled button: "I'm going" until it is answered, then tickets. --}}
					<div class="mt-5 flex flex-wrap items-center gap-2" data-event-actions>
						@if ($signedIn)
							@if ($attending)
							<x-ui.button variant="outline" :href="route('events.unattend', ['id' => $event->id])" data-method="post" title="You're going. Click to take yourself off the list.">
								<i class="bi bi-star-fill text-primary" aria-hidden="true"></i> You're going
							</x-ui.button>
							@else
							<x-ui.button variant="primary" :href="route('events.attend', ['id' => $event->id])" data-method="post">
								<i class="bi bi-star" aria-hidden="true"></i> I'm going
							</x-ui.button>
							@endif
						@else
							{{-- signed out: sign in, then they're on the list (#2578). Route::has guard:
							     a stale route cache just after a deploy left pending-action.start
							     unregistered and this page fataled (EVENTREPO-10E); fall back to plain
							     sign-in until the route resolves. --}}
							<x-ui.button variant="primary" :href="Route::has('pending-action.start') ? route('pending-action.start', ['action' => 'attend', 'type' => 'event', 'id' => $event->id]) : route('login')" rel="nofollow" title="Sign in to save {{ $event->name }} to your list">
								<i class="bi bi-star" aria-hidden="true"></i> I'm going
							</x-ui.button>
						@endif
						@if ($ticket)
						<x-ui.button :variant="$attending ? 'primary' : 'outline'" :href="$ticket" target="_blank" rel="noopener noreferrer">
							<i class="bi bi-ticket-perforated" aria-hidden="true"></i> Tickets
						</x-ui.button>
						@endif
						{{-- Google, or a file for Apple Calendar and Outlook (#2530). A span and a list,
						     not divs: the actions row is one flat block. --}}
						<span class="relative inline-block" x-data="{ open: false }" @keydown.escape="open = false; $refs.toggle.focus()" @click.away="open = false">
							<x-ui.button type="button" variant="outline" x-ref="toggle" @click="open = !open" aria-haspopup="true" ::aria-expanded="open.toString()" aria-controls="add-to-calendar-menu">
								<i class="bi bi-calendar-plus" aria-hidden="true"></i> Add to calendar
								<i class="bi bi-chevron-down text-xs" aria-hidden="true"></i>
							</x-ui.button>
							<ul id="add-to-calendar-menu" x-show="open" style="display: none"
								class="absolute left-0 mt-1 w-56 bg-card border border-border rounded-lg shadow-lg z-50 py-1">
								<li>
									<a href="{{ $event->getGoogleCalendarLink() }}" target="_blank" rel="nofollow noopener" @click="open = false"
										class="flex items-center gap-2 px-4 py-2 text-sm text-foreground hover:bg-accent focus:bg-accent focus:outline-none transition-colors">
										<i class="bi bi-google" aria-hidden="true"></i> Google Calendar
									</a>
								</li>
								<li>
									<a href="{{ route('events.ical', ['event' => $event]) }}" rel="nofollow" @click="open = false"
										class="flex items-center gap-2 px-4 py-2 text-sm text-foreground hover:bg-accent focus:bg-accent focus:outline-none transition-colors">
										<i class="bi bi-download" aria-hidden="true"></i> Download .ics
										<span class="text-muted-foreground">(Apple, Outlook)</span>
									</a>
								</li>
							</ul>
						</span>
						@if ($link = $event->primary_link)
						<x-ui.button variant="ghost" :href="$link" target="_blank" rel="noopener noreferrer">
							<i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Event link
						</x-ui.button>
						@endif
						<x-ui.button type="button" variant="ghost" data-share="{{ $event->name }}">
							<i class="bi bi-share" aria-hidden="true"></i> Share
						</x-ui.button>
					</div>
					</div>

			{{-- The flyer at its own shape, with the description beside it where there is
			     room; under it for a wide photo or on a phone (#2510). --}}
			@php $photo = $event->getPrimaryPhoto(); @endphp
			@if ($photo || $event->description)
			<div class="flex flex-wrap items-start gap-6">
				@if ($photo)
				<x-show-photo :photo="$photo" :alt="$event->name.($event->venueLabel() ? ' @ '.$event->venueLabel() : '')" group="event-main" class="shrink-0" />
				@endif

				@if ($event->description)
				<div class="flex-1 min-w-[min(100%,16rem)] rounded-lg border border-border bg-card shadow">
					<div class="prose max-w-none p-6 space-y-4 break-words">
						{!! nl2br(e($event->description)) !!}
					</div>
				</div>
				@endif
			</div>
			@endif

				@if ($relatedThreads->isNotEmpty())
				<div class="rounded-lg border border-border bg-card shadow">
					{{-- the heading of the other cards, over a list that runs edge to edge --}}
					<div class="px-6 py-4 border-b border-border">
						<h2 class="text-xl font-semibold flex items-center gap-2">
							<i class="bi bi-chat-dots" aria-hidden="true"></i>
							Related Threads
						</h2>
					</div>
					<div class="divide-y divide-border">
						@foreach ($relatedThreads as $thread)
						<div>
							<div class="flex items-center justify-between px-4 py-3 bg-muted/20">
								<h3 class="font-semibold text-foreground">
									<a href="{{ route('threads.show', [$thread->id]) }}" class="hover:text-primary transition-colors">{{ $thread->name }}</a>
								</h3>
								<a href="{{ route('threads.show', [$thread->id]) }}" class="text-xs text-muted-foreground hover:text-primary transition-colors">View thread <i class="bi bi-arrow-right"></i></a>
							</div>
							<div class="divide-y divide-border">
								{{-- Thread body --}}
								<div class="flex">
									<div class="hidden sm:flex flex-col items-center gap-1 py-3 px-2 bg-muted/30 border-r border-border w-24 flex-shrink-0 text-center">
										@if (isset($thread->user))
										@include('users.avatar', ['user' => $thread->user, 'size' => 'md'])
										<a href="{{ route('users.show', [$thread->user]) }}" class="text-xs font-medium text-foreground hover:text-primary leading-tight break-all">{{ $thread->user->name }}</a>
										<span class="text-xs text-muted-foreground">{{ $thread->created_at->format('M j, Y') }}</span>
										@else
										<div class="w-10 h-10 rounded-full bg-muted flex items-center justify-center"><i class="bi bi-person text-muted-foreground/40"></i></div>
										<span class="text-xs text-muted-foreground italic">Deleted</span>
										@endif
									</div>
									<div class="flex-1 min-w-0 p-3">
										<div class="sm:hidden flex items-center gap-2 mb-2 pb-2 border-b border-border">
											@if (isset($thread->user))
											@include('users.avatar', ['user' => $thread->user, 'size' => 'sm'])
											<a href="{{ route('users.show', [$thread->user]) }}" class="text-sm font-medium hover:text-primary">{{ $thread->user->name }}</a>
											@endif
											<span class="text-xs text-muted-foreground ml-auto">{{ $thread->created_at->diffForHumans() }}</span>
										</div>
										<div class="prose prose-sm max-w-none dark:prose-invert">
											@if (isset($thread->user) && $thread->user->can('trust_thread'))
												{!! $thread->body !!}
											@else
												{{ $thread->body }}
											@endif
										</div>
									</div>
								</div>
								@foreach ($thread->posts as $post)
								<div class="flex" id="post-{{ $post->id }}">
									<div class="hidden sm:flex flex-col items-center gap-1 py-3 px-2 bg-muted/30 border-r border-border w-24 flex-shrink-0 text-center">
										@if (isset($post->user))
										@include('users.avatar', ['user' => $post->user, 'size' => 'md'])
										<a href="{{ route('users.show', [$post->user]) }}" class="text-xs font-medium text-foreground hover:text-primary leading-tight break-all">{{ $post->user->name }}</a>
										<span class="text-xs text-muted-foreground">{{ $post->created_at->format('M j, Y') }}</span>
										@else
										<div class="w-10 h-10 rounded-full bg-muted flex items-center justify-center"><i class="bi bi-person text-muted-foreground/40"></i></div>
										<span class="text-xs text-muted-foreground italic">Deleted</span>
										@endif
									</div>
									<div class="flex-1 min-w-0 p-3">
										<div class="sm:hidden flex items-center gap-2 mb-2 pb-2 border-b border-border">
											@if (isset($post->user))
											@include('users.avatar', ['user' => $post->user, 'size' => 'sm'])
											<a href="{{ route('users.show', [$post->user]) }}" class="text-sm font-medium hover:text-primary">{{ $post->user->name }}</a>
											@endif
											<span class="text-xs text-muted-foreground ml-auto">{{ $post->created_at->diffForHumans() }}</span>
										</div>
										<div class="prose prose-sm max-w-none dark:prose-invert">
											@if (isset($post->user) && $post->user->can('trust_post'))
												{!! $post->body !!}
											@else
												{{ $post->body }}
											@endif
										</div>
									</div>
								</div>
								@endforeach
							</div>
						</div>
						@endforeach
					</div>
				</div>
				@endif

		</div>

		<!-- Sidebar -->
		<div class="lg:col-span-1 space-y-6">
			
		<!-- Event Details Card -->
		<x-show-card class="space-y-4">
							
							<!-- Series, Type, Promoter -->
							<div class="space-y-2">
								<div class="items-center text-sm">
									@if (!empty($event->series))
									<span>
										<a href="{{ route('series.show', $event->series) }}" class="text-muted-foreground font-bold hover:text-foreground transition-colors">
											{{ $event->series->name }}
										</a>
										<span class="mx-1 text-muted-foreground">series</span>
									</span>
									@endif

									<span class="text-muted-foreground font-bold">
										<a href="/events/type/{{$event->eventType->slug }}" class="hover:text-foreground">
											{{ $event->eventType->name }}
										</a>
									</span>

									@if ($event->promoter)
									<span>
										<span class="mx-1 text-muted-foreground">by</span>
										<a href="/entities/{{$event->promoter->slug }}" class="text-muted-foreground font-bold hover:text-foreground transition-colors underline-offset-2 hover:underline">
											{{ $event->promoter->name }}
										</a>
									</span>
									@elseif ($event->promoterLabel())
									<span>
										<span class="mx-1 text-muted-foreground">by</span>
										<span class="text-muted-foreground font-bold">{{ $event->promoterLabel() }}</span>
									</span>
									@endif

								</div>


							<!-- Follower Count (Admin only) -->
							@if ($signedIn && $user->hasGroup('super_admin'))
							@php $followerCount = $event->event_responses_count ?? 0; @endphp
							<div class="flex items-center text-sm text-muted-foreground">
								<i class="bi bi-star mr-2 h-4 w-4"></i>
								<span>{{ $followerCount }} {{ Str::plural('follower', $followerCount) }}</span>
							</div>
							@endif

						</div>

				<!-- Related Entities -->
				@unless ($event->entities->isEmpty())
				<div class="space-y-2">
					<div class="flex flex-wrap gap-2">
						@foreach ($event->entities as $entity)
							<x-entity-badge :entity="$entity" context="events" />
						@endforeach
					</div>
				</div>
				@endunless

				<!-- Tags -->
				@unless ($event->tags->isEmpty())
				<div class="flex flex-wrap gap-2">
					@foreach ($event->tags as $tag)
						<x-tag-badge :tag="$tag" context="events" />
					@endforeach
				</div>
				@endunless
		</x-show-card>

					<!-- Photo Upload -->
					@if ($user && $user->can('update', $event))
					<x-show-card>
						<form action="/events/{{ $event->id }}/photos" class="dropzone border-2 border-dashed border-muted-foreground/40 rounded-lg p-4 text-center cursor-pointer hover:border-muted-foreground/60 transition-colors" id="myDropzone" method="POST">
							<input type="hidden" name="_token" value="{{ csrf_token() }}">
						</form>
					</x-show-card>
					@endif

                    <!-- Photos Section -->
                    @include('partials.photo-gallery-tw', ['event' => $event, 'entity' => null, 'series' => null, 'lightboxGroup' => 'event-gallery'])		
					
					
                    <!-- Audio Section -->
					@include('embeds.playlist-tw', ['event' => $event, 'entity' => null, 'series' => null])

				</div>
			</div>

@stop

@section('scripts.footer')

@if ($user && $user->can('update', $event))
<script>
$(document).ready(function(){
	const fireAlert = function(options) {
		if (window.Swal && typeof window.Swal.fire === 'function') {
			return window.Swal.fire(options);
		}

		const message = options.text || options.title || 'Alert';
		if (options.showCancelButton) {
			const confirmed = window.confirm(message);
			return Promise.resolve({ value: confirmed, isConfirmed: confirmed });
		}

		window.alert(message);
		return Promise.resolve({ value: true, isConfirmed: true });
	};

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
					fireAlert({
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
    onPage(function (signal) {
        const fireAlert = function(options) {
            if (window.Swal && typeof window.Swal.fire === 'function') {
                return window.Swal.fire(options);
            }

            const message = options.text || options.title || 'Alert';
            if (options.showCancelButton) {
                const confirmed = window.confirm(message);
                return Promise.resolve({ value: confirmed, isConfirmed: confirmed });
            }

            window.alert(message);
            return Promise.resolve({ value: true, isConfirmed: true });
        };

        // Event actions dropdown toggle
        const menuButton = document.getElementById('event-menu-button');
        const menu = document.getElementById('event-actions-menu');

        if (menuButton && menu) {
            menuButton.addEventListener('click', function(e) {
                e.stopPropagation();
                menu.classList.toggle('hidden');
            });

            document.addEventListener('click', function(e) {
                if (!menu.contains(e.target) && !menuButton.contains(e.target)) {
                    menu.classList.add('hidden');
                }
            }, { signal });
        }

        // Queue-only actions (the Instagram posts) post via fetch and show the
        // JSON reply in a popup, so the page doesn't reload. A redirect-and-flash
        // round trip can lose the message to the embed requests sharing the session.
        document.querySelectorAll('form[data-ajax-action]').forEach(function(form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();

                if (menu) {
                    menu.classList.add('hidden');
                }

                const button = form.querySelector('button[type="submit"]');
                if (button) button.disabled = true;

                fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin'
                }).then(function(response) {
                    return response.json().then(function(data) {
                        return { ok: response.ok, data: data };
                    });
                }).then(function(result) {
                    fireAlert({
                        title: result.data.title || (result.ok ? 'Queued' : 'Error'),
                        text: result.data.message || 'Could not start the Instagram post. Please try again.',
                        icon: result.ok ? 'success' : 'error',
                        timer: result.ok ? 3000 : undefined,
                        showConfirmButton: !result.ok
                    });
                }).catch(function() {
                    fireAlert({
                        title: 'Error',
                        text: 'Could not start the Instagram post. Please try again.',
                        icon: 'error'
                    });
                }).finally(function() {
                    if (button) button.disabled = false;
                });
            });
        });

        // Invalidate embed cache when returning from a save
        @if(session('flash_message') && session('flash_message.level') === 'success')
        if (typeof EmbedLoader !== 'undefined') {
            EmbedLoader.invalidateCache('events', '{{ $event->slug }}');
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
                    // Clear the cache and reload (full-size embeds, not minimal)
                    EmbedLoader.refresh('events', slug, { endpoint: 'embeds' }).then(function(embeds) {
                        // Find the playlist container and update it
                        var playlistEl = document.querySelector('.playlist-id[data-resource-type="events"]');
                        if (playlistEl && embeds && embeds.length > 0) {
                            var html = '<div class="space-y-4">';
                            embeds.forEach(function(embed) {
                                html += '<div class="rounded-lg overflow-hidden">' + embed + '</div>';
                            });
                            html += '</div>';
                            playlistEl.innerHTML = html;
                        }
                        
                        // Show success message
						fireAlert({
							title: 'Embeds Refreshed',
							text: 'The embed cache has been cleared and reloaded.',
							icon: 'success',
							timer: 2000,
							showConfirmButton: false
						});
                        
                        // Restore button
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }).catch(function(error) {
                        console.error('Error refreshing embeds:', error);
						fireAlert({
							title: 'Error',
							text: 'Failed to refresh embeds. Please try again.',
							icon: 'error'
						});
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
