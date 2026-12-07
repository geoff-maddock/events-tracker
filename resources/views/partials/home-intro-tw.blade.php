{{--
    The top of the home page (#2511). A signed-out visitor gets a panel that
    gives three short reasons to register, with Register and Log in;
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
<div class="relative mb-6 rounded-xl border border-border bg-gradient-to-br from-primary/10 via-background to-accent/5 shadow-sm p-5 md:p-6
	has-[[data-dismissible][hidden]]:mb-4 has-[[data-dismissible][hidden]]:p-0 has-[[data-dismissible][hidden]]:border-0 has-[[data-dismissible][hidden]]:bg-none has-[[data-dismissible][hidden]]:shadow-none">
	<h1 class="text-3xl md:text-4xl font-bold text-foreground pr-10">{{ config('app.tagline') }}</h1>

	<div id="home-pitch" data-dismissible="home-pitch">
		<button type="button" data-dismiss="home-pitch" aria-label="Hide this introduction" title="Hide this introduction"
			class="absolute top-3 right-3 p-2 rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground transition-colors">
			<i class="bi bi-x-lg" aria-hidden="true"></i>
		</button>

		<p class="mt-2 text-base md:text-lg text-muted-foreground max-w-3xl">
			Pittsburgh's shows in one calendar. A free account lets you:
		</p>

		{{-- only what an account adds: browsing needs none --}}
		<ul class="mt-3 flex flex-col md:flex-row md:flex-wrap gap-x-6 gap-y-1.5 text-sm md:text-base text-foreground">
			<li class="flex items-center gap-2"><i class="bi bi-bell text-primary" aria-hidden="true"></i><span>Follow artists and venues, and get their new dates by email</span></li>
			<li class="flex items-center gap-2"><i class="bi bi-star text-primary" aria-hidden="true"></i><span>Keep the shows you're going to</span></li>
			<li class="flex items-center gap-2"><i class="bi bi-plus-circle text-primary" aria-hidden="true"></i><span>Add events yourself</span></li>
		</ul>

		<div class="mt-4 flex flex-wrap items-center gap-3">
			<a href="{{ route('register') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-primary text-primary-foreground font-semibold hover:bg-primary/90 transition-colors shadow-sm">
				<i class="bi bi-person-plus" aria-hidden="true"></i>
				<span>Register</span>
			</a>
			<a href="{{ route('login') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg border border-border bg-card text-foreground font-medium hover:bg-accent transition-colors">
				<i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
				<span>Log in</span>
			</a>
		</div>
	</div>
	{{-- before first paint, so a closed introduction doesn't flash --}}
	<script>
		try { if (localStorage.getItem('dismissed:home-pitch') === '1') { document.getElementById('home-pitch').hidden = true; } } catch (e) {}
	</script>
</div>
@endauth
