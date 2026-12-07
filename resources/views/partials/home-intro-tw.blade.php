{{--
    The top of the home page (#2511): the page title, and for a signed-out
    visitor one line saying what the site is, with Register and Log in. The ×
    hides that line in this browser (resources/assets/js/dismiss.js). A
    signed-in user gets the title alone, so the events start at the top.
--}}
<!-- Hero Section -->
<div class="mb-4">
	<h1 class="text-2xl md:text-3xl font-bold text-foreground">{{ config('app.tagline') }}</h1>
	@guest
	<div id="home-pitch" data-dismissible="home-pitch" class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-muted-foreground">
		<p class="min-w-0">{{ config('app.app_name') }} is a calendar of Pittsburgh shows, weekly series, venues and artists, kept by the people who go.</p>
		<span class="flex items-center gap-2">
			<a href="{{ route('register') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-primary text-primary-foreground font-medium hover:bg-primary/90 transition-colors">
				<i class="bi bi-person-plus" aria-hidden="true"></i>
				<span>Register</span>
			</a>
			<a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-border text-foreground font-medium hover:bg-accent transition-colors">
				<i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
				<span>Log in</span>
			</a>
			<button type="button" data-dismiss="home-pitch" aria-label="Hide this introduction" class="p-1.5 rounded-lg hover:bg-accent hover:text-foreground transition-colors">
				<i class="bi bi-x-lg" aria-hidden="true"></i>
			</button>
		</span>
	</div>
	{{-- before first paint, so a closed introduction doesn't flash --}}
	<script>
		try { if (localStorage.getItem('dismissed:home-pitch') === '1') { document.getElementById('home-pitch').hidden = true; } } catch (e) {}
	</script>
	@endguest
</div>
