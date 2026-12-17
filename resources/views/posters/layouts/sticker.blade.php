{{-- Sticker wall: a tilted header, a sticker with the count, a row per event (flyer, date block, name) and a closing bar. --}}
@php
	$g = \App\Services\Posters\PosterLayouts::geometry('sticker', $poster);
	$parts = $g->parts();
	$plan = \App\Services\Posters\PosterLayouts::extras('sticker', $poster, $decos ?? [], $g);
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	@include('posters.partials.extras', ['at' => $plan->at('header', 'behind'), 'anim' => $parts['header']])
	<g class="{{ $parts['header']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['header']['delay']) }}">
		<g transform="rotate({{ $g::HEADER_TILT }} 540 130)">
			<rect x="60" y="48" width="960" height="188" rx="18" fill="{{ $p['panel'] }}"/>
			<text x="100" y="118" class="ph" font-size="40" fill="{{ $p['highlight'] }}" letter-spacing="4">{{ $g->title }}</text>
			<text x="96" y="208" class="ph" font-size="{{ $g->bigSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $g->big }}</text>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('header', 'on'), 'anim' => $parts['header']])

	@include('posters.partials.extras', ['at' => $plan->at('badge', 'behind'), 'anim' => $parts['badge']])
	<g class="{{ $parts['badge']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['badge']['delay']) }}">
		<g transform="translate(918 150) rotate(12)">
			<g class="pm-spin">
				<circle r="82" fill="{{ $p['accents'][0][0] }}" stroke="{{ $p['line'] }}" stroke-width="6"/>
				<text y="6" text-anchor="middle" class="ph" font-size="{{ $g->countSize }}" fill="{{ $p['accents'][0][1] }}">{{ $poster->total }}</text>
				<text y="38" text-anchor="middle" class="ph" font-size="17" fill="{{ $p['accents'][0][1] }}">THINGS TO DO</text>
			</g>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('badge', 'on'), 'anim' => $parts['badge']])

	@foreach ($poster->featured as $n => $event)
		@php
			['y' => $y, 'tilt' => $tilt, 'fs' => $fs, 'lh' => $lh, 'ty' => $ty, 'meta' => $meta, 'squeeze' => $squeeze] = $g->rows[$n];
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
			$lines = $event['lines'];
		@endphp
		@include('posters.partials.extras', ['at' => $plan->at("card-$n", 'behind'), 'anim' => $parts["card-$n"]])
		<g class="{{ $parts["card-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["card-$n"]['delay']) }}">
			<g transform="translate(78 {{ $y + 8 }}) rotate({{ $tilt }} 72 72)" filter="url(#poster-shadow)">
				<rect x="-8" y="-8" width="160" height="160" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
				@if ($event['photo'])
				<image href="{{ $event['photo'] }}" x="0" y="0" width="144" height="144" preserveAspectRatio="xMidYMid slice"/>
				@else
				<rect width="144" height="144" fill="{{ $fill }}"/>
				<text x="72" y="92" text-anchor="middle" class="ph" font-size="44" fill="{{ $onFill }}">{{ $event['month'] }}</text>
				@endif
			</g>
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("card-$n", 'on'), 'anim' => $parts["card-$n"]])
		@include('posters.partials.extras', ['at' => $plan->at("date-$n", 'behind'), 'anim' => $parts["date-$n"]])
		<g class="{{ $parts["date-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["date-$n"]['delay']) }}">
			<g transform="translate(270 {{ $y + 4 }})">
				<g class="pm-bob" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($n * 0.3) }}">
					<rect width="130" height="150" rx="16" fill="{{ $fill }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
					<text x="65" y="46" text-anchor="middle" class="ph" font-size="30" fill="{{ $onFill }}">{{ $event['dow'] }}</text>
					<text x="65" y="126" text-anchor="middle" class="ph" font-size="78" fill="{{ $onFill }}" letter-spacing="-3">{{ $event['day'] }}</text>
				</g>
			</g>
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("date-$n", 'on'), 'anim' => $parts["date-$n"]])
		@include('posters.partials.extras', ['at' => $plan->at("text-$n", 'behind'), 'anim' => $parts["text-$n"]])
		<g class="{{ $parts["text-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["text-$n"]['delay']) }}">
			@foreach ($lines as $k => $line)
			<text x="432" y="{{ $ty + $k * $lh }}" class="ph" font-size="{{ $fs }}" fill="{{ $p['ink'] }}" letter-spacing="-1" @if ($squeeze[$k]) textLength="608" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
			@endforeach
			@if ($meta !== '')
			<text x="434" y="{{ $ty + (count($lines) - 1) * $lh + 48 }}" class="pb" font-size="30" fill="{{ $p['ink'] }}" opacity=".75">{{ $meta }}</text>
			@endif
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("text-$n", 'on'), 'anim' => $parts["text-$n"]])
	@endforeach

	@include('posters.partials.extras', ['at' => $plan->at('footer', 'behind'), 'anim' => $parts['footer']])
	<g class="{{ $parts['footer']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['footer']['delay']) }}">
		<g transform="rotate({{ $g::FOOTER_TILT }} 540 {{ $g->footY + 60 }})">
			<rect x="60" y="{{ $g->footY }}" width="960" height="118" rx="18" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
			<g class="pm-pulse">
				<text x="100" y="{{ $g->footY + 74 }}" class="ph" font-size="44" fill="{{ $p['footerText'] }}">{{ $g->footText }}</text>
			</g>
			<text x="980" y="{{ $g->footY + 74 }}" text-anchor="end" class="ph" font-size="40" fill="{{ $p['footerHighlight'] }}">ARCANE.CITY</text>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('footer', 'on'), 'anim' => $parts['footer']])

</svg>
