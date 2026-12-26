{{--
    The top of the home page (#2511): the page title, and the welcome panel
    (what the site is, what you can do here, the main actions) that the link
    beside the title opens and closes.

    It starts closed for everyone, so the events are on the first screen
    (#2549); a signed-out visitor gets one line saying what the site is, and
    opening the panel is remembered in their browser.
--}}
@php $signedIn = auth()->check(); @endphp
<!-- Hero Section -->
<div id="home-intro" class="group relative mb-4">
	<div class="relative rounded-lg border border-transparent group-[.is-open]:overflow-hidden group-[.is-open]:mb-6 group-[.is-open]:p-4 sm:group-[.is-open]:p-6 md:group-[.is-open]:p-8 group-[.is-open]:border-border group-[.is-open]:shadow-sm group-[.is-open]:bg-gradient-to-br from-primary/10 via-background to-accent/5">
		<!-- Header with Toggle -->
		<div class="flex items-center justify-between gap-4">
			<div class="flex-1">
				<h1 class="font-bold text-foreground text-2xl md:text-3xl group-[.is-open]:text-3xl md:group-[.is-open]:text-4xl lg:group-[.is-open]:text-5xl">
					{{ config('app.tagline')}}
				</h1>
			</div>
			@include('posters.partials.link-tw', ['route' => 'posters.window', 'params' => ['window' => 'this-week']])
			<button type="button"
				id="home-toggle"
				aria-controls="home-content"
				aria-expanded="false"
				class="flex-shrink-0 inline-flex items-center gap-1.5 px-2 py-1.5 rounded-lg text-sm text-muted-foreground hover:text-foreground hover:bg-accent transition-colors">
				<span class="group-[.is-open]:hidden">About<span class="hidden sm:inline"> {{ config('app.app_name') }}</span></span>
				<span class="hidden group-[.is-open]:inline sr-only">Hide the introduction</span>
				<i class="bi text-base bi-chevron-down" id="home-chevron" aria-hidden="true"></i>
			</button>
		</div>

		@guest
		<p class="mt-1 text-muted-foreground group-[.is-open]:hidden">Concerts, club nights and shows in Pittsburgh, day by day.</p>
		@endguest

		<!-- Collapsible Content -->
		<div id="home-content" class="space-y-4 md:space-y-6 pt-4 md:pt-6 hidden">
			<p class="text-base md:text-lg text-muted-foreground max-w-3xl">
				{{ config('app.app_name') }} is your calendar and guide to the vibrant Pittsburgh scene — events, weekly series, venues, artists, promoters, and everything in between.
			</p>
			@guest
			<x-help-video key="overview" />
			@endguest
			<!-- Features Grid -->
			<div class="grid grid-cols-1 md:grid-cols-3 gap-2 md:gap-4">
				<div class="flex items-start gap-3 p-3 md:p-4 rounded-lg bg-card/50 border border-border/50">
					<div class="flex-shrink-0 w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center">
						<i class="bi bi-calendar-event text-primary text-xl"></i>
					</div>
					<div>
						<h2 class="font-semibold text-foreground mb-1">Discover Events</h2>
						<p class="text-sm text-muted-foreground">Find concerts, shows, and happenings across Pittsburgh</p>
					</div>
				</div>

				<div class="flex items-start gap-3 p-3 md:p-4 rounded-lg bg-card/50 border border-border/50">
					<div class="flex-shrink-0 w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center">
						<i class="bi bi-people text-primary text-xl"></i>
					</div>
					<div>
						<h2 class="font-semibold text-foreground mb-1">Connect</h2>
						<p class="text-sm text-muted-foreground">Follow artists, venues, and promoters you love</p>
					</div>
				</div>

				<div class="flex items-start gap-3 p-3 md:p-4 rounded-lg bg-card/50 border border-border/50">
					<div class="flex-shrink-0 w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center">
						<i class="bi bi-plus-circle text-primary text-xl"></i>
					</div>
					<div>
						<h2 class="font-semibold text-foreground mb-1">Contribute</h2>
						<p class="text-sm text-muted-foreground">Add events and help grow the community</p>
					</div>
				</div>
			</div>

			<!-- Quick Actions -->
			<div>
				<h2 class="text-lg font-semibold text-foreground mb-3">Quick Actions</h2>
				<div class="flex flex-wrap gap-2 md:gap-3">
					<!-- Browse Actions -->
					<a href="{!! URL::route('events.index') !!}"
						class="inline-flex items-center gap-2 px-3 py-2 text-sm md:px-4 md:py-2.5 md:text-base bg-card border border-border text-foreground rounded-lg hover:bg-accent hover:border-primary/30 transition-all group">
						<i class="bi bi-calendar-event text-muted-foreground group-hover:text-primary transition-colors"></i>
						<span class="font-medium">All Events</span>
					</a>

					<a href="{!! URL::route('series.index') !!}"
						class="inline-flex items-center gap-2 px-3 py-2 text-sm md:px-4 md:py-2.5 md:text-base bg-card border border-border text-foreground rounded-lg hover:bg-accent hover:border-primary/30 transition-all group">
						<i class="bi bi-collection text-muted-foreground group-hover:text-primary transition-colors"></i>
						<span class="font-medium">Event Series</span>
					</a>

					<a href="{!! URL::route('entities.index') !!}"
						class="inline-flex items-center gap-2 px-3 py-2 text-sm md:px-4 md:py-2.5 md:text-base bg-card border border-border text-foreground rounded-lg hover:bg-accent hover:border-primary/30 transition-all group">
						<i class="bi bi-people text-muted-foreground group-hover:text-primary transition-colors"></i>
						<span class="font-medium">Artists &amp; Venues</span>
					</a>
										<!-- Divider -->
					<div class="w-px bg-border self-stretch hidden sm:block"></div>

					<a href="{!! URL::route('events.create') !!}"
						class="inline-flex items-center gap-2 px-3 py-2 text-sm md:px-4 md:py-2.5 md:text-base bg-accent text-foreground border-2 border-primary rounded-lg hover:bg-accent/80 transition-all shadow-sm">
						<i class="bi bi-plus-lg"></i>
						<span class="font-medium">Add Event</span>
					</a>

					<a href="{!! URL::route('series.create') !!}"
						class="inline-flex items-center gap-2 px-3 py-2 text-sm md:px-4 md:py-2.5 md:text-base bg-accent text-foreground border-2 border-primary rounded-lg hover:bg-accent/80 transition-all shadow-sm">
						<i class="bi bi-plus-lg"></i>
						<span class="font-medium">Add Series</span>
					</a>

					<a href="{!! URL::route('entities.create') !!}"
						class="inline-flex items-center gap-2 px-3 py-2 text-sm md:px-4 md:py-2.5 md:text-base bg-accent text-foreground border-2 border-primary rounded-lg hover:bg-accent/80 transition-all shadow-sm">
						<i class="bi bi-plus-lg"></i>
						<span class="font-medium">Add Artist or Venue</span>
					</a>

					@guest
					<a href="{!! URL::route('register') !!}"
						class="inline-flex items-center gap-2 px-3 py-2 text-sm md:px-4 md:py-2.5 md:text-base bg-accent text-foreground rounded-lg hover:bg-accent/80 transition-all border border-border">
						<i class="bi bi-person-plus"></i>
						<span class="font-medium">Register</span>
					</a>
					<a href="{!! URL::route('login') !!}"
						class="inline-flex items-center gap-2 px-3 py-2 text-sm md:px-4 md:py-2.5 md:text-base bg-accent text-foreground rounded-lg hover:bg-accent/80 transition-all border border-border">
						<i class="bi bi-box-arrow-in-right"></i>
						<span class="font-medium">Login</span>
					</a>
					@endguest
				</div>
			</div>
		</div>
	</div>
</div>
<script>
// the link beside the title; a visitor who opened the panel gets it open again, a signed-in user does not
(function () {
	const intro = document.getElementById('home-intro');
	const button = document.getElementById('home-toggle');
	const content = document.getElementById('home-content');
	const chevron = document.getElementById('home-chevron');
	const remember = {{ $signedIn ? 'false' : 'true' }};

	function set(open) {
		intro.classList.toggle('is-open', open);
		content.classList.toggle('hidden', !open);
		chevron.classList.toggle('bi-chevron-up', open);
		chevron.classList.toggle('bi-chevron-down', !open);
		button.setAttribute('aria-expanded', open ? 'true' : 'false');
	}

	// before first paint, so the panel doesn't flash closed
	try {
		if (remember && localStorage.getItem('homeContentCollapsed') === 'false') set(true);
	} catch (e) {}

	button.addEventListener('click', function () {
		const open = content.classList.contains('hidden');
		set(open);
		if (remember) {
			try { localStorage.setItem('homeContentCollapsed', open ? 'false' : 'true'); } catch (e) {}
		}
	});
})();
</script>
