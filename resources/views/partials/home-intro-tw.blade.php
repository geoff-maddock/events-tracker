{{--
    The top of the home page (#2511). A signed-out visitor gets a panel that
    says what the site is and what an account is for, with Register and Log in;
    its × closes it in this browser (resources/assets/js/dismiss.js), leaving
    the title. A signed-in user gets the title alone, so the events start at
    the top.
--}}
<!-- Hero Section -->
@auth
<div class="mb-4">
	<h1 class="text-2xl md:text-3xl font-bold text-foreground">{{ config('app.tagline') }}</h1>
</div>
@else
{{-- once the introduction is closed ([hidden]) the panel is only the title, so it drops its frame --}}
<div class="relative mb-6 rounded-xl border border-border bg-gradient-to-br from-primary/10 via-background to-accent/5 shadow-sm p-5 md:p-8
	has-[[data-dismissible][hidden]]:mb-4 has-[[data-dismissible][hidden]]:p-0 has-[[data-dismissible][hidden]]:border-0 has-[[data-dismissible][hidden]]:bg-none has-[[data-dismissible][hidden]]:shadow-none">
	<h1 class="text-3xl md:text-4xl font-bold text-foreground pr-10">{{ config('app.tagline') }}</h1>

	<div id="home-pitch" data-dismissible="home-pitch">
		<button type="button" data-dismiss="home-pitch" aria-label="Hide this introduction" title="Hide this introduction"
			class="absolute top-3 right-3 p-2 rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground transition-colors">
			<i class="bi bi-x-lg" aria-hidden="true"></i>
		</button>

		<p class="mt-2 text-base md:text-lg text-muted-foreground max-w-3xl">
			{{ config('app.app_name') }} is the calendar of Pittsburgh's shows, weekly series, venues and artists, kept up by the people who go to them.
		</p>

		<ul class="mt-4 grid gap-x-6 gap-y-2 sm:grid-cols-3 text-sm text-foreground max-w-4xl">
			<li class="flex items-start gap-2">
				<i class="bi bi-calendar-event text-primary mt-0.5" aria-hidden="true"></i>
				<span><span class="font-semibold">See what's on.</span> <span class="text-muted-foreground">Tonight, this weekend and the weeks ahead.</span></span>
			</li>
			<li class="flex items-start gap-2">
				<i class="bi bi-bell text-primary mt-0.5" aria-hidden="true"></i>
				<span><span class="font-semibold">Follow who you like.</span> <span class="text-muted-foreground">Hear when an artist, venue or series has a new date.</span></span>
			</li>
			<li class="flex items-start gap-2">
				<i class="bi bi-plus-circle text-primary mt-0.5" aria-hidden="true"></i>
				<span><span class="font-semibold">Add your own.</span> <span class="text-muted-foreground">List a show in a minute; a flyer fills in most of it.</span></span>
			</li>
		</ul>

		<div class="mt-5 flex flex-wrap items-center gap-3">
			<a href="{{ route('register') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-primary text-primary-foreground font-semibold hover:bg-primary/90 transition-colors shadow-sm">
				<i class="bi bi-person-plus" aria-hidden="true"></i>
				<span>Register</span>
			</a>
			<a href="{{ route('login') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg border border-border bg-card text-foreground font-medium hover:bg-accent transition-colors">
				<i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
				<span>Log in</span>
			</a>
			<span class="text-sm text-muted-foreground">Free, and you can browse without an account.</span>
		</div>
	</div>
	{{-- before first paint, so a closed introduction doesn't flash --}}
	<script>
		try { if (localStorage.getItem('dismissed:home-pitch') === '1') { document.getElementById('home-pitch').hidden = true; } } catch (e) {}
	</script>
</div>
@endauth
