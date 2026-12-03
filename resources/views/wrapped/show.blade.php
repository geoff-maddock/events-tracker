{{--
    Arcane City Wrapped (#2507): the full-screen story of one user's year.

    A page of its own rather than layouts.app-tw: no sidebar, no site scripts.
    resources/assets/js/wrapped.js draws the cards from the payload below,
    which App\Services\UserWrappedBuilder computed for the owner.

    $owner   the user whose year this is ($user is the signed-in viewer)
    $wrapped the stored App\Models\UserWrapped
    $back    where Close leads

    The owner can save it as a video (resources/assets/js/wrapped-video.js),
    which reads the photos through users.wrapped.image.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<meta name="theme-color" content="#0f0c14">
	<title>{{ $wrapped->year }} Wrapped | {{ config('app.app_name') }}</title>
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;900&family=Archivo:wght@400;500;700;800&display=swap" rel="stylesheet">
	@vite(['resources/css/wrapped.css', 'resources/assets/js/wrapped.js'])
</head>
<body>
	<main class="stage" id="stage" aria-label="{{ $owner->name }}'s {{ $wrapped->year }} Wrapped"
		@if ($isOwner) data-images="{{ route('users.wrapped.image', ['user' => $owner->id, 'year' => $wrapped->year]) }}" @endif>
		<div class="chrome">
			<div class="ticks" id="ticks" aria-hidden="true"></div>
			<div class="bar">
				<span>arcane.city wrapped</span>
				<div>
					<button type="button" id="snd" aria-pressed="false">Sound off</button>
					<button type="button" id="pp">Pause</button>
					<a href="{{ $back }}" id="close">Close</a>
				</div>
			</div>
		</div>

		<div class="start" id="start">
			<div class="mos" id="smos" aria-hidden="true"></div>
			<p class="label">{{ $owner->name }}, it's here</p>
			<h1>{{ $isOwner ? 'Your' : 'Their' }} {{ $wrapped->year }} <span>wrapped</span></h1>
			<button type="button" class="go" id="go" autofocus><i></i>Play with sound</button>
			<button type="button" class="quiet" id="quiet">Start without sound</button>
		</div>

		<div id="slides"></div>

		<div class="nav">
			<button type="button" id="prev" aria-label="Previous card"></button>
			<button type="button" id="next" aria-label="Next card"></button>
		</div>
		<p class="sr-only" id="live" aria-live="polite"></p>

		@if ($isOwner)
			{{-- Save as video: the canvas the video is drawn on while it records, then the result --}}
			<div class="rec" id="rec" role="dialog" aria-modal="true" aria-label="Save as video" hidden>
				<canvas id="rec-canvas" width="1080" height="1920" aria-hidden="true"></canvas>
				<video id="rec-video" controls playsinline hidden></video>
				<div class="recbar">
					<p id="rec-status" role="status"></p>
					<div class="endrow">
						<button type="button" class="btn" id="rec-share" hidden>Share</button>
						<a class="btn" id="rec-save" hidden>Download</a>
						<button type="button" class="btn alt" id="rec-close">Cancel</button>
					</div>
				</div>
			</div>
		@endif
	</main>

	<noscript><p style="position:fixed;inset:auto 0 0;padding:1rem;text-align:center">The Wrapped needs JavaScript to play.</p></noscript>

	<script type="application/json" id="wrapped-data">{!! json_encode($wrapped->payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
</body>
</html>
