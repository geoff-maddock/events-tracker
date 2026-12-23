{{-- Trial of a player that keeps playing across page changes (#2607, phase 0). The bar is
     built by player-trial.js and sits outside <body>, which is the only part Turbo replaces. --}}
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<meta name="turbo-prefetch" content="false">
	<title>Player trial, page {{ $page }}</title>
	@vite(['resources/css/tailwind.css', 'resources/assets/js/player-trial.js'])
	<style>
		#trial-bar { position: fixed; inset: auto 0 0 0; z-index: 50; max-height: 60vh; overflow-y: auto; padding: .75rem 1rem calc(.75rem + env(safe-area-inset-bottom)); background: hsl(var(--card)); color: hsl(var(--foreground)); border-top: 2px solid hsl(var(--primary)); font-size: .875rem; }
		#trial-bar .row { display: flex; flex-wrap: wrap; gap: .5rem; margin-block: .5rem; align-items: center; }
		#trial-bar button { padding: .375rem .625rem; border: 1px solid hsl(var(--border)); border-radius: .5rem; }
		#trial-bar button:disabled { opacity: .4; }
		#trial-bar iframe { display: block; width: 100%; border: 0; }
		#trial-bar input[type=range] { flex: 1; min-width: 8rem; }
		#trial-bar pre { max-height: 8rem; overflow: auto; white-space: pre-wrap; font-size: .75rem; }
		body { padding-bottom: 60vh; }
	</style>
</head>
<body class="bg-background text-foreground">
	<main id="trial-page" data-page="{{ $page }}" data-queue-url="{{ route('player.queue') }}" data-bandcamp-url="{{ route('player.trial.bandcamp') }}" class="max-w-2xl mx-auto p-4 space-y-4">
		<x-page-header :title="'Player trial, page '.$page" />
		<nav class="flex flex-wrap gap-2" aria-label="Trial pages">
			@for ($i = 1; $i <= \App\Http\Controllers\PlayerTrialController::PAGES; $i++)
			<a href="{{ route('player.trial', ['page' => $i]) }}" @if ($i === $page) aria-current="page" @endif
				class="px-4 py-2 bg-card border border-border rounded-lg hover:bg-accent">Page {{ $i }}</a>
			@endfor
		</nav>
		<form method="post" action="{{ route('player.trial.store', ['page' => $page]) }}">
			@csrf
			<button type="submit" id="trial-save" class="px-4 py-2 bg-card border border-border rounded-lg hover:bg-accent">Save (goes to page {{ $next }})</button>
		</form>
		<ol class="list-decimal pl-5 space-y-1">
			<li>Press Play in the bar below, then change pages with the links here. The music should not stop.</li>
			<li>Use your browser's Back button, then Save.</li>
			<li>Press "Jump to the end" and wait for the next track. On a phone, do it again and lock the screen straight away.</li>
			<li>Press "Bandcamp", start it with its own button, and change pages again.</li>
			<li>If Bandcamp stays blank, press "Check Bandcamp" and wait for "Check finished" in the log.</li>
			<li>Press "Copy results" and send them back, with a word on what you heard.</li>
		</ol>
	</main>
</body>
</html>
