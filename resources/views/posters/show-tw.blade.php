@extends('layouts.app-tw')

@section('title', 'Poster: ' . $poster->title)
@section('description', 'A poster of what is coming up: ' . $poster->title . '. Save it and share it.')
@section('meta.robots')
<meta name="robots" content="noindex, follow">
@endsection

@section('content')
<x-page-header title="Poster">
	<x-slot:above>
		<a href="{{ $poster->backUrl }}" class="text-primary hover:underline"><i class="bi bi-arrow-left" aria-hidden="true"></i> {{ $poster->backLabel }}</a>
	</x-slot:above>
	{{ $poster->title }}: what's coming up, as a picture to save and share.
</x-page-header>

@if ($poster->isEmpty())
	<x-empty-state icon="bi-calendar-x" boxed>
		Nothing public is coming up here yet, so there's no poster to make.
		<x-slot:actions>
			<x-ui.button href="{{ $poster->backUrl }}" variant="outline">Back to {{ $poster->backLabel }}</x-ui.button>
		</x-slot:actions>
	</x-empty-state>
@else
<div class="grid gap-8 lg:grid-cols-[minmax(0,30rem)_1fr]">
	<div>
		<div class="relative overflow-hidden rounded-lg border border-border shadow"
			data-poster
			data-filename="{{ $poster->filename }}"
			data-share-title="{{ $poster->title }} on Arcane City"
			data-share-url="{{ url()->full() }}">
			@include(\App\Services\Posters\PosterLayouts::view($layout), ['poster' => $poster, 'p' => $palette, 'decos' => $decos])
		</div>
		<div class="mt-4 flex flex-wrap gap-2">
			<x-ui.button type="button" data-poster-save>
				<i class="bi bi-download" aria-hidden="true"></i> Save image
			</x-ui.button>
			<x-ui.button type="button" variant="outline" data-poster-video hidden>
				<i class="bi bi-film" aria-hidden="true"></i> <span data-poster-video-label>Save video</span>
			</x-ui.button>
			<x-ui.button type="button" variant="outline" data-poster-share>
				<i class="bi bi-share" aria-hidden="true"></i> Share
			</x-ui.button>
		</div>
		<p class="mt-2 text-sm text-muted-foreground">
			Saves a 1080 × 1350 picture, the shape of an Instagram post, or a 9 second video of it moving. Only public events are on it.
		</p>
	</div>

	<div class="space-y-8">
		<section aria-labelledby="poster-layouts">
			<h2 id="poster-layouts" class="mb-3 text-lg font-semibold">Layout</h2>
			<div class="flex flex-wrap gap-2">
				@foreach ($layouts as $key => $option)
				<a href="{{ request()->fullUrlWithQuery(['layout' => $key]) }}"
					@if ($key === $layout) aria-current="true" @endif
					@class([
						'rounded-lg border px-4 py-2 transition-colors',
						'border-primary bg-primary/10' => $key === $layout,
						'border-border hover:bg-accent' => $key !== $layout,
					])>
					<span class="block font-medium">{{ $option['label'] }}</span>
					<span class="block text-xs text-muted-foreground">{{ $option['description'] }}</span>
				</a>
				@endforeach
			</div>
		</section>

		<section aria-labelledby="poster-palettes">
			<h2 id="poster-palettes" class="mb-1 text-lg font-semibold">Colours</h2>
			<p class="mb-3 text-sm text-muted-foreground">Each palette is after a scene. {{ $palettes[$suggested]['label'] }} suits this list.</p>
			<div class="grid gap-2 sm:grid-cols-2">
				@foreach ($palettes as $key => $option)
				<a href="{{ request()->fullUrlWithQuery(['palette' => $key]) }}"
					@if ($key === $paletteKey) aria-current="true" @endif
					@class([
						'flex items-center gap-3 rounded-lg border px-3 py-2 transition-colors',
						'border-primary bg-primary/10' => $key === $paletteKey,
						'border-border hover:bg-accent' => $key !== $paletteKey,
					])>
					<span class="flex shrink-0 -space-x-1" aria-hidden="true">
						@foreach (['bg' => $option['bg'], 'panel' => $option['panel'], 'accent' => $option['accents'][0][0], 'accent2' => $option['accents'][1][0]] as $part => $swatch)
						<span class="h-6 w-6 rounded-full border border-border" style="{{ \App\Services\Posters\PosterPalettes::swatchCss($swatch, $option['gradients'][$part] ?? null) }}"></span>
						@endforeach
					</span>
					<span class="min-w-0">
						<span class="block font-medium">
							{{ $option['label'] }}
							@if ($key === $suggested)
							<span class="ml-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs text-primary">Suggested</span>
							@endif
						</span>
						<span class="block text-xs text-muted-foreground">{{ $option['scene'] }}</span>
					</span>
				</a>
				@endforeach
			</div>
		</section>

		<section aria-labelledby="poster-extras">
			<h2 id="poster-extras" class="mb-1 text-lg font-semibold">Extras</h2>
			<p class="mb-3 text-sm text-muted-foreground">Turn on as many as you like: animals walk along the edges, plants hang over, fruit and sparkles ring the dates, music drifts out.</p>
			<div class="flex flex-wrap gap-2">
				@foreach ($decorations as $key => $set)
				@php $on = in_array($key, $decos, true); @endphp
				<a href="{{ request()->fullUrlWithQuery(['deco' => \App\Services\Posters\PosterDecorations::toggled($decos, $key) ?: null]) }}"
					data-poster-deco="{{ $key }}" data-on="{{ $on ? 'true' : 'false' }}"
					@class([
						'inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm transition-colors',
						'border-primary bg-primary/10 font-medium' => $on,
						'border-border hover:bg-accent' => ! $on,
					])>
					<svg viewBox="-50 -50 100 100" class="h-6 w-6" aria-hidden="true">@include('posters.partials.motif', ['name' => \App\Services\Posters\PosterDecorations::icon($key), 'p' => $palette])</svg>
					{{ $set['label'] }}
					@if ($on)
					<i class="bi bi-check-lg" aria-hidden="true"></i><span class="sr-only">(on)</span>
					@endif
				</a>
				@endforeach
			</div>
		</section>

		<section aria-labelledby="poster-events">
			<h2 id="poster-events" class="mb-3 text-lg font-semibold">On this poster</h2>
			<ul class="space-y-1 text-sm">
				@foreach ($poster->featured as $event)
				<li>
					<a href="{{ $event['url'] }}" class="text-primary hover:underline">{{ $event['name'] }}</a>
					<span class="text-muted-foreground">· {{ ucfirst(strtolower($event['dow'])) }} {{ ucfirst(strtolower($event['month'])) }} {{ $event['day'] }}@if ($event['venue']) · {{ $event['venue'] }}@endif</span>
				</li>
				@endforeach
			</ul>
			@if ($poster->more > 0)
			<p class="mt-2 text-sm">
				<a href="{{ $poster->backUrl }}" class="text-primary hover:underline">{{ $poster->more }} more on {{ $poster->backLabel }}</a>
			</p>
			@endif
		</section>
	</div>
</div>
@endif
@stop

@section('footer')
	@vite(['resources/assets/js/posters.js'])
@stop
