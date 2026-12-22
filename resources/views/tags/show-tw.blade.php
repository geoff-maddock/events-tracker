@extends('layouts.app-tw')

{{-- name-based links also resolve here; the slug form is the canonical one --}}
@if (isset($tagObject) && $tagObject)
@section('canonical')
<link rel="canonical" href="{{ \App\Services\SeoMeta::canonicalFor('/tags/'.$tagObject->slug) }}">
@endsection
@endif

@section('title')
@if (isset($tag))
{{ Str::ucfirst($tag) }} Events, Artists & Series in Pittsburgh
@else
Tags
@endif
@endsection

@section('content')

<div class="mx-auto px-6 py-8 max-w-[2400px]">
	<div class="space-y-6">
		<!-- Back Button -->
		<div class="flex items-center gap-4">
			<a href="{{ url('/tags') }}" class="inline-flex items-center gap-2 px-3 py-2 text-sm border border-border rounded-lg hover:bg-accent transition-colors">
				<i class="bi bi-arrow-left"></i>
				Back to Tags
			</a>
		</div>

		<!-- Header Section -->
		<x-page-header record>
			<x-slot:title>{{ isset($tag) ? $tag : 'Tags' }}</x-slot:title>
				@if (isset($tagObject))
					@if ($tagObject->tagType)
					<p class="text-xl text-muted-foreground mt-1">{{ $tagObject->tagType->name }}</p>
					@endif
					@if ($tagObject->description)
					<p class="mt-2 text-muted-foreground">{{ $tagObject->description }}</p>
					@endif
				@endif

			<!-- Actions (Follow + More Menu) -->
			@if (isset($tagObject))
			<x-slot:actions>
				@include('posters.partials.link-tw', ['route' => 'posters.tag', 'params' => $tagObject])
				@if (!$signedIn)
				{{-- signed out: sign in, then it is followed (#2578). Labelled, since a lone
				     star means nothing to a first-time visitor (most arrive here from search).
				     Route::has guard: a stale route cache just after a deploy left
				     pending-action.start unregistered and this page fataled (EVENTREPO-10E);
				     fall back to plain sign-in until the route resolves. --}}
				<a href="{{ Route::has('pending-action.start') ? route('pending-action.start', ['action' => 'follow', 'type' => 'tag', 'id' => $tagObject->id]) : route('login') }}"
					rel="nofollow"
					class="inline-flex items-center gap-1.5 p-2 rounded-lg hover:bg-accent transition-colors text-sm font-medium text-foreground"
					title="Sign in to follow {{ $tagObject->name }}">
					<i class="bi bi-star text-muted-foreground text-xl" aria-hidden="true"></i>
					<span>Follow</span>
				</a>
				@endif
				@if ($signedIn)
				@php
					$following = $user->getTagsFollowing();
					$isFollowing = $following->contains($tagObject);
				@endphp

				<!-- Follow/Unfollow Star -->
				<a data-method="post" href="{{ $isFollowing ? route('tags.unfollow', ['id' => $tagObject->id]) : route('tags.follow', ['id' => $tagObject->id]) }}"
					class="p-2 rounded-lg hover:bg-accent transition-colors"
					aria-label="{{ $isFollowing ? 'Unfollow' : 'Follow' }}"
					title="{{ $isFollowing ? 'Unfollow' : 'Follow' }}">
					<i class="bi {{ $isFollowing ? 'bi-star-fill text-warning' : 'bi-star text-muted-foreground' }} text-xl"></i>
				</a>

				<!-- Edit/Delete Menu (creator or admin; delete is admin-only) -->
				@can('update', $tagObject)
				<div class="relative" x-data="{ open: false }">
					<button @click="open = !open" type="button"
						class="p-2 rounded-lg hover:bg-accent transition-colors text-muted-foreground hover:text-foreground"
						aria-haspopup="true" :aria-expanded="open" title="More actions">
						<i class="bi bi-three-dots"></i>
					</button>
					<div x-show="open" @click.away="open = false" x-cloak
						class="absolute right-0 mt-1 w-48 bg-card border border-border rounded-lg shadow-lg z-20">
						<div class="py-1">
							<a href="{{ route('tags.edit', $tagObject) }}" class="flex items-center gap-2 px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors">
								<i class="bi bi-pencil"></i>
								Edit Tag
							</a>
							@can('delete', $tagObject)
							<form method="POST" action="{{ route('tags.destroy', $tagObject) }}" class="inline-block w-full" data-confirm="Are you sure you want to delete this tag?">
								@csrf
								@method('DELETE')
								<button type="submit" class="flex items-center gap-2 px-4 py-2 text-sm text-destructive hover:bg-destructive/10 transition-colors w-full text-left">
									<i class="bi bi-trash"></i>
									Delete Tag
								</button>
							</form>
							@endcan
							@if ($signedIn && $user->hasGroup('super_admin'))
							<form method="POST" action="{{ route('tags.instagramPost', $tagObject->slug) }}" class="inline-block w-full" data-confirm="Post the next upcoming {{ $tagObject->name }} events to Instagram?" data-confirm-button="Yes, post to Instagram">
								@csrf
								<button type="submit" class="flex items-center gap-2 px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors w-full text-left">
									<i class="bi bi-instagram"></i>
									Post to Instagram
								</button>
							</form>
							<form method="POST" action="{{ route('tags.instagramStories', $tagObject->slug) }}" class="inline-block w-full" data-confirm="Post every upcoming {{ $tagObject->name }} event to Instagram Stories?" data-confirm-button="Yes, post the stories">
								@csrf
								<button type="submit" class="flex items-center gap-2 px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors w-full text-left">
									<i class="bi bi-instagram"></i>
									Post stories to Instagram
								</button>
							</form>
							@endif
						</div>
					</div>
				</div>
				@endcan
				@endif
			</x-slot:actions>
			@endif
		</x-page-header>

		@if (!empty($wrappedYear) && isset($tagObject))
			@include('wrapped.subject-link-tw', [
				'wrappedUrl' => route('tags.wrapped', ['tag' => $tagObject->slug, 'year' => $wrappedYear]),
				'wrappedYear' => $wrappedYear,
				'wrappedName' => $tagObject->name,
			])
		@endif

		<!-- Section Jump Links -->
		@if(count($upcomingEvents) > 0 || count($pastEvents) > 0 || count($entities) > 0 || count($series) > 0 || !empty($tagObject))
		<div class="flex flex-wrap gap-2">
			@if(count($upcomingEvents) > 0)
			<a href="#upcoming-events" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
				<i class="bi bi-calendar-event mr-2"></i>
				Upcoming Events
			</a>
			@endif
			@if(count($pastEvents) > 0)
			<a href="#past-events" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
				<i class="bi bi-clock-history mr-2"></i>
				Past Events
			</a>
			@endif
			@if(count($entities) > 0)
			<a href="#entities" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
				<i class="bi bi-people mr-2"></i>
				Artists &amp; Venues
			</a>
			@endif
			@if(count($series) > 0)
			<a href="#series" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
				<i class="bi bi-collection mr-2"></i>
				Series
			</a>
			@endif
			@if (!empty($tagObject))
			@include('player.launch-tw', ['query' => ['source' => 'upcoming', 'filters' => ['tag' => $tagObject->slug]], 'label' => 'Play this tag', 'variant' => 'chip'])
			@endif
		</div>
		@endif

		<!-- Related Tags Section -->
		@if(isset($tagObject) && isset($relatedTags) && count($relatedTags) > 0)
		<div>
			<div class="flex items-center justify-between mb-4">
				<h2 class="text-lg font-semibold text-foreground">Related Tags</h2>
				@if ($signedIn && $user->hasGroup('super_admin'))
				<div class="flex items-center text-sm text-muted-foreground">
					<i class="bi bi-star mr-2 h-4 w-4"></i>
					<span>{{ count($tagObject->followers()) }} {{ Str::plural('follower', count($tagObject->followers())) }}</span>
				</div>
				@endif
			</div>
			<div class="flex flex-wrap gap-2">
				@foreach($relatedTags as $relatedTagName => $count)
				@php
					$relatedTagSlug = \Illuminate\Support\Str::slug($relatedTagName);
				@endphp
				<a href="/tags/{{ $relatedTagSlug }}" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-card border border-border text-foreground hover:bg-accent transition-colors">
					<span class="font-medium">{{ $relatedTagName }}</span>
					<span class="text-xs text-muted-foreground">({{ $count }})</span>
				</a>
				@endforeach
			</div>
		</div>
		@endif

		<!-- Content Sections -->
		<div class="space-y-8">
			<!-- Upcoming Events Section -->
			@if(count($upcomingEvents) > 0)
			<div id="upcoming-events" class="scroll-mt-6">
				<div class="flex items-baseline gap-3 mb-4">
					<h2 class="text-2xl font-semibold text-foreground">Upcoming Events</h2>
					<a href="{{ url('/events?filters[tag]=' . $slug) }}" class="text-sm text-muted-foreground hover:text-foreground transition-colors">
						View all
					</a>
					<x-card-view-switch class="ml-auto self-center" />
				</div>
				<div class="event-grid-tw">
					@foreach ($upcomingEvents->take(16) as $event)
					@include('events.card-tw', ['event' => $event, 'series' => null, 'entity' => null])
					@endforeach
				</div>
			</div>
			@endif

			<!-- Past Events Section -->
			@if(count($pastEvents) > 0)
			<div id="past-events" class="scroll-mt-6">
				<div class="flex items-baseline gap-3 mb-4">
					<h2 class="text-2xl font-semibold text-foreground">Past Events</h2>
					<a href="{{ url('/events?filters[tag]=' . $slug) }}" class="text-sm text-muted-foreground hover:text-foreground transition-colors">
						View all
					</a>
					<x-card-view-switch class="ml-auto self-center" />
				</div>
				<div class="event-grid-tw">
					@foreach ($pastEvents->take(8) as $event)
					@include('events.card-tw', ['event' => $event, 'series' => null, 'entity' => null])
					@endforeach
				</div>
			</div>
			@endif

			<!-- Entities Section -->
			@if(isset($entities) && count($entities) > 0)
			<div id="entities" class="scroll-mt-6">
				<div class="flex items-baseline gap-3 mb-4">
					<h2 class="text-2xl font-semibold text-foreground">Artists &amp; Venues</h2>
					<a href="{{ url('/entities?filters[tag]=' . $slug) }}" class="text-sm text-muted-foreground hover:text-foreground transition-colors">
						View all
					</a>
				</div>
				<div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-3 3xl:grid-cols-4">
					@foreach ($entities->take(8) as $entity)
					@include('entities.card-tw', ['entity' => $entity, 'series' => null, 'event' => null])
					@endforeach
				</div>
			</div>
			@endif

			<!-- Series Section -->
			@if(isset($series) && count($series) > 0)
			<div id="series" class="scroll-mt-6">
				<div class="flex items-baseline gap-3 mb-4">
					<h2 class="text-2xl font-semibold text-foreground">Series</h2>
					<a href="{{ url('/series?filters[tag]=' . $slug) }}" class="text-sm text-muted-foreground hover:text-foreground transition-colors">
						View all
					</a>
				</div>
				<div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-3 3xl:grid-cols-4">
					@foreach ($series->take(8) as $s)
					@include('series.card-tw', ['series' => $s, 'entity' => null, 'event' => null])
					@endforeach
				</div>
			</div>
			@endif

			<!-- No Content Message -->
			@if(count($series) == 0 && count($upcomingEvents) == 0 && count($pastEvents) == 0 && count($entities) == 0)
			<x-empty-state icon="bi-tag" boxed>No content found for this tag.</x-empty-state>
			@endif
		</div>
	</div>
</div>

@stop
