{{--
    Arcane City Wrapped: the full-screen story of a year. A user's (#2507), or
    that of a tag, entity, series or the site (#2521).

    A page of its own rather than layouts.app-tw: no sidebar, no site scripts.
    resources/assets/js/wrapped.js draws the cards from the payload below,
    which a builder in App\Services computed.

    $name    whose year it is
    $wrapped the stored App\Models\UserWrapped or SubjectWrapped
    $label   the line over the start screen's heading
    $heading what goes before the year there ("Your"), if anything
    $images  where the video reads its photos from; null when this viewer
             can't save it as a video (resources/assets/js/wrapped-video.js)
    $back    where Close leads
    $publish the make-public switch of an entity's or series' Wrapped, for
             whoever may flip it: ['url' => ..., 'public' => bool]; optional
    $more    a link on the last card: ['url' => ..., 'label' => ...]; optional
    $description, $preview  for link previews of a public one; optional
--}}
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<meta name="theme-color" content="#0f0c14">
	<title>{{ $name }}: {{ $wrapped->year }} Wrapped | {{ config('app.app_name') }}</title>
	@isset($description)
		<meta name="description" content="{{ $description }}">
		<meta property="og:title" content="{{ $name }}: {{ $wrapped->year }} Wrapped">
		<meta property="og:description" content="{{ $description }}">
		<meta property="og:type" content="website">
		<meta property="og:url" content="{{ url()->current() }}">
		@if (!empty($preview))
			<meta property="og:image" content="{{ $preview }}">
		@endif
	@endisset
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;900&family=Archivo:wght@400;500;700;800&display=swap" rel="stylesheet">
	@vite(['resources/css/wrapped.css', 'resources/assets/js/wrapped.js'])
</head>
<body>
	<main class="stage" id="stage" aria-label="{{ $name }}: {{ $wrapped->year }} Wrapped"
		@if ($images) data-images="{{ $images }}" @endif
		@if (!empty($publish)) data-publish="{{ $publish['url'] }}" data-public="{{ $publish['public'] ? 1 : 0 }}" data-token="{{ csrf_token() }}" @endif
		@if (!empty($more)) data-more="{{ $more['url'] }}" data-more-label="{{ $more['label'] }}" @endif>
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
			<p class="label">{{ $label }}</p>
			<h1>{{ $heading ? $heading.' ' : '' }}{{ $wrapped->year }} <span>wrapped</span></h1>
			<button type="button" class="go" id="go" autofocus><i></i>Play with sound</button>
			<button type="button" class="quiet" id="quiet">Start without sound</button>
		</div>

		<div id="slides"></div>

		<div class="nav">
			<button type="button" id="prev" aria-label="Previous card"></button>
			<button type="button" id="next" aria-label="Next card"></button>
		</div>
		<p class="sr-only" id="live" aria-live="polite"></p>

		@if ($images)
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
