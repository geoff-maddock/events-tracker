{{-- /player with the player bar on (#2607): the same player, filling a window of its own. --}}
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	@unless ($meta['indexable'])
	<meta name="robots" content="noindex, follow">
	@endunless
	<link rel="canonical" href="{{ $meta['url'] }}">
	<meta name="theme-color" content="#0f172a"/>
	<meta name="csrf-token" content="{{ csrf_token() }}">
	<title>{{ $meta['title'] }}</title>
	<meta name="description" content="{{ $meta['description'] }}">
	<meta property="og:type" content="website">
	<meta property="og:site_name" content="{{ config('app.app_name') }}">
	<meta property="og:title" content="{{ $meta['title'] }}">
	<meta property="og:description" content="{{ $meta['description'] }}">
	<meta property="og:url" content="{{ $meta['url'] }}">
	<meta property="og:image" content="{{ $meta['image'] }}">
	<meta name="twitter:card" content="summary_large_image">
	<script type="application/ld+json">
{!! json_encode($meta['jsonLd'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
	</script>

	<script>
		(function() {
			var theme = '{{ config("app.default_theme") }}';
			try { theme = localStorage.getItem('theme') || theme; } catch (e) { /* storage blocked */ }
			document.documentElement.classList.add(theme);
		})();
	</script>

	@include('partials.player', ['mode' => 'window', 'query' => request()->getQueryString() ?? ''])
	@vite(['resources/css/tailwind.css', 'resources/assets/js/player/index.js'])
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.2/font/bootstrap-icons.css">
</head>
<body class="bg-background text-foreground">
	<h1 class="sr-only">{{ config('app.app_name') }} Player</h1>
	<noscript>The player needs JavaScript.</noscript>
</body>
</html>
