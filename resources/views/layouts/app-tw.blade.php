<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta property="og:url" content="{{ \App\Services\SeoMeta::canonicalUrl(request()) }}">
	<meta property="og:type" content="@yield('og-type', 'website')">
	<meta property="og:title" content="@yield('title', config('app.app_name'))">
	<meta property="og:image" content="@yield('og-image', url('/').'/images/arcane-city-promo.jpg')">
	<meta property="og:description" content="@yield('og-description', 'A calendar of events, concerts, club nights, weekly and monthly events series, promoters, artists, producers, djs and venues.')">
	<meta name="description" content="@yield('description', 'A calendar of events, concerts, club nights, weekly and monthly events series, promoters, artists, producers, djs and venues.')">
	<meta property="fb:app_id" content="{{ config('app.fb_app_id') }}">
	@hasSection('canonical')
	@yield('canonical')
	@else
	<link rel="canonical" href="{{ \App\Services\SeoMeta::canonicalUrl(request()) }}">
	@endif
	@hasSection('meta.robots')
	@yield('meta.robots')
	@elseif (($seoNoindex ?? false) || \App\Services\SeoMeta::shouldNoindex(request()))
	<meta name="robots" content="noindex, follow">
	@endif
	@yield('facebook.meta')
	@yield('google.event.json')
	@yield('entity.json')
	@yield('page.json')
	<meta name="theme-color" content="#0f172a"/>
	<meta name="csrf-token" content="{{ csrf_token() }}">
	<title>@yield('title','Event Guide') | {{ config('app.app_name')}}</title>
	@include('partials.page-visits')
	@include('partials.player', ['mode' => 'dock'])

	<!-- Theme initialization script - must run before page renders to prevent flash -->
	<script>
		(function() {
			// a browser with storage blocked throws on any read: fall back to the defaults
			let stored = {};
			try { stored = { theme: localStorage.getItem('theme'), cardView: localStorage.getItem('card-view') }; } catch (e) {}
			const theme = stored.theme || '{{ $theme ?? config("app.default_theme") }}';
			document.documentElement.classList.add(theme);
			// cards as compact rows, a grid or posters (#2512, #2533): what the link asks
			// for (?view=posters), else the visitor's choice, else rows on a phone
			const views = ['list', 'grid', 'posters'];
			const asked = new URLSearchParams(window.location.search).get('view');
			if (views.includes(asked)) {
				try { localStorage.setItem('card-view', asked); } catch (e) {}
			}
			const cardView = views.includes(asked) ? asked : stored.cardView;
			document.documentElement.dataset.cardView = views.includes(cardView)
				? cardView
				: (window.matchMedia('(max-width: 639px)').matches ? 'list' : 'grid');
		})();
	</script>

	<link rel="manifest" href="/manifest.json">
	<link rel="apple-touch-icon" href="/apple-icon-180x180.png">
	<link rel="alternate" type="application/rss+xml" href="{{ url('rss') }}"
		title="RSS Feed {{ config('app.app_name')}}">

	<!-- Vite-managed app assets -->
	@vite(['resources/css/tailwind.css', 'resources/assets/js/app.js'])

	@yield('select2.include')

	<!-- Icons (deferred to avoid render-blocking) -->
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.2/font/bootstrap-icons.css" media="print" onload="applyDeferredStyles(this)">
	<noscript><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.2/font/bootstrap-icons.css"></noscript>
	<!-- Lightbox -->
	<link href="{{ asset('/css/lightbox.min.css') }}" rel="stylesheet" type="text/css" media="print" onload="applyDeferredStyles(this)">

	<!-- Full Calendar -->
	@yield('calendar.include')

	@if (config('app.analytics') !== "")
	@include ('partials.analytics')
	@endif

	<style>
		/* WCAG 1.4.1: links within prose/body-text must be distinguishable by more than color */
		.prose a {
			text-decoration: underline;
			text-underline-offset: 2px;
		}
	</style>
</head>
<body>
	<a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[3000] focus:px-4 focus:py-2 focus:rounded-lg focus:bg-card focus:text-foreground focus:border focus:border-border focus:shadow-lg">Skip to main content</a>
	<script>
		// Set body theme class from localStorage
		(function() {
			const theme = localStorage.getItem('theme') || '{{ $theme ?? config("app.default_theme") }}';
			document.body.classList.add(theme);
		})();
	</script>
	@if (config('app.google_tags') !== "")
	<!-- Google Tag Manager (noscript) -->
	<noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ config('app.google_tags')}}"
	height="0" width="0" class="hidden" title="Google Tag Manager"></iframe></noscript>
	<!-- End Google Tag Manager (noscript) -->
	@endif

	@includeWhen(\App\Services\FunnelEvents::enabled(), 'partials.funnel-events')

	@include('partials.toasts')

	<div class="layout-shell-tw flex min-h-screen lg:h-screen bg-background">
		<!-- Sidebar -->
		@include('partials.sidebar-tw')

		<!-- Main Content -->
		{{-- min-w-0: without it a wide table or widget stretches the column, and the top bar with it, past a phone's screen (#2508) --}}
		<div class="flex-1 min-w-0 flex flex-col bg-background lg:overflow-hidden">
			<!-- Top Bar -->
			@include('partials.topbar-tw')

			<!-- Main Content Area -->
			{{-- <main> is the box that scrolls, so it spans the column: its scrollbar is then at the window's edge,
			     not at the edge of the 2400px content in the middle of a very wide screen.
			     relative: an absolutely positioned descendant with no positioned parent (every sr-only label) is then
			     placed inside <main> and scrolls with it. Without it such a label far down a list sits that far down
			     the page itself, and the window gets a scrollbar of its own beside this one. --}}
			<main id="main-content" tabindex="-1" class="focus:outline-none relative flex-1 min-w-0 w-full overflow-x-hidden overflow-y-auto bg-background flex flex-col">
				{{-- the content is capped and centred here. It fills <main>'s height, and inside it the page grows and
				     the footer doesn't, so on a short page the footer sits at the bottom of the window (#2513). --}}
				<div class="flex-1 w-full min-w-0 max-w-[2400px] mx-auto p-4 md:p-6 flex flex-col">
				{{-- the wrapper, not the page's own container, is the flex item: an mx-auto container would shrink to its content --}}
				<div class="flex-1 w-full min-w-0">
				@sectionMissing('session-messages')
					@include('partials.session-messages')
				@endif

				@yield('content')
				</div>

				@include('partials.footer-tw')
				</div>
			</main>
		</div>
	</div>

	{{-- data-turbo-eval="false": these run once and stay for the pages that follow, when a page change
	     only swaps the body (partials/page-visits). A page's own inline scripts run each time. --}}
	<!-- Alpine.js for reactive components; pinned, so a new release can't change the site unannounced -->
	<script defer data-turbo-eval="false" src="https://cdn.jsdelivr.net/npm/alpinejs@3.17.4/dist/cdn.min.js" integrity="sha384-5/joNqFnRyVWzXp99bHot6RHG+EksGp+USSgZwPar7T9SD9PKKER37n/8bXBAZGd" crossorigin="anonymous"></script>

	<script data-turbo-eval="false" src="{{ asset('/js/jquery-3.5.1.min.js') }}"></script>
	{{-- select2 loads up front only on pages that declare it; custom.js fetches it for any other page with a .select2 field --}}
	@hasSection('select2.include')
	<script data-turbo-eval="false" src="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.full.min.js" integrity="sha384-HCjW0//bc6Gu9bS3OISjenLhzVqjRipLVVj9LZtzKu+FYXXOZVCN7WDv2TYxCfmo" crossorigin="anonymous"></script>
	@endif
	<script data-turbo-eval="false" src="https://cdnjs.cloudflare.com/ajax/libs/lightbox2/2.10.0/js/lightbox.min.js"></script>
	<script>
		// the lightbox builds its own markup with no names: label its arrows, and give the picture the alt
		// text of the thumbnail that opened it
		$(function () {
			// its markup and its click handler went with the last page's body
			if (window.lightbox && !document.getElementById('lightbox')) {
				lightbox.enable();
				lightbox.build();
			}
			$('.lb-prev').attr({ 'aria-label': 'Previous image', role: 'button' });
			$('.lb-next').attr({ 'aria-label': 'Next image', role: 'button' });
			$('.lb-close').attr({ 'aria-label': 'Close', role: 'button', tabindex: '0' });
			// it is a link with no address, so a key press has to do what a click does
			$('.lb-close').on('keydown', function (e) {
				if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					$(this).trigger('click');
				}
			});
			$('.lb-image').attr('alt', '');
			// on body, where the lightbox listens: its own handler stops the click there
			$('body').on('click', 'a[data-lightbox]', function () {
				$('.lb-image').attr('alt', $(this).find('img').attr('alt') || $(this).attr('data-title') || '');
			});
			// a player or video pasted into a description comes with no title on its frame
			$('main iframe:not([title])').attr('title', 'Embedded media');
		});
	</script>
	<script data-turbo-eval="false" src="{{ asset('/js/auto-submit.js') }}"></script>
	<script data-turbo-eval="false" src="{{ asset('/js/embed-cache.js') }}?v={{ @filemtime(public_path('js/embed-cache.js')) }}"></script>
	<script data-turbo-eval="false" src="{{ asset('/js/custom.js') }}?v={{ @filemtime(public_path('js/custom.js')) }}"></script>
	<script data-turbo-eval="false" src="{{ asset('/js/player-launcher.js') }}?v={{ @filemtime(public_path('js/player-launcher.js')) }}"></script>
	<script data-turbo-eval="false" src="{{ asset('/js/password-toggle.js') }}"></script>
	
	@yield('scripts.footer')
	@yield('footer')
	@include('flash')

	@auth
		{{-- Never stack two modals: the just-registered activation prompt wins,
		     then onboarding (not over an event's own follow card, #2602), then the seasonal Wrapped prompt (#2507), then the
		     feedback prompt. --}}
		@if(session('show_verification_notice'))
			@include('partials.verify-email-modal', ['email' => session('show_verification_notice'), 'emailChanged' => session('verification_notice_reason') === 'email-changed'])
		@elseif(session('show_onboarding') || (empty($followOffer) && auth()->user()->shouldSeeOnboarding()))
			@include('partials.onboarding-modal')
		@elseif(!empty($wrappedPrompt))
			@include('wrapped.prompt-tw', ['prompt' => $wrappedPrompt])
		@elseif(!empty($feedbackPrompt))
			@include('partials.feedback-modal', ['payload' => $feedbackPrompt])
		@endif
	@endauth
</body>
</html>
