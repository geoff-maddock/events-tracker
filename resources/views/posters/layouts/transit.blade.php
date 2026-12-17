{{-- Transit map: a line roundel and title, one line drawn down the poster with a stop per event (date on the left, name and flyer on the right) and a train riding it, ending at the terminal. --}}
@php
	$g = \App\Services\Posters\PosterLayouts::geometry('transit', $poster);
	$parts = $g->parts();
	$plan = \App\Services\Posters\PosterLayouts::extras('transit', $poster, $decos ?? [], $g);
	$lineX = $g::LINE_X;
	$lineTop = $g::LINE_TOP;
	$footY = $g->footY;
	[$lineFill, $onLine] = $p['accents'][0];
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	@include('posters.partials.extras', ['at' => $plan->at('header', 'behind'), 'anim' => $parts['header']])
	<g class="{{ $parts['header']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['header']['delay']) }}">
		<rect x="60" y="50" width="960" height="200" rx="20" fill="{{ $p['panel'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<text x="262" y="118" class="ph" font-size="28" fill="{{ $p['highlight'] }}" letter-spacing="6">{{ $g->kicker }}</text>
		@if ($g->range !== '')
		<text x="990" y="118" text-anchor="end" class="ph" font-size="26" fill="{{ $p['highlight'] }}">{{ $g->range }}</text>
		@endif
		<text x="258" y="{{ $g->titleY }}" class="ph" font-size="{{ $g->titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $g->title }}</text>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('header', 'on'), 'anim' => $parts['header']])
	@include('posters.partials.extras', ['at' => $plan->at('roundel', 'behind'), 'anim' => $parts['roundel']])
	<g class="{{ $parts['roundel']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['roundel']['delay']) }}">
		<g transform="translate({{ $g::ROUNDEL_X }} {{ $g::ROUNDEL_Y }})">
			<circle r="{{ $g::ROUNDEL_R }}" fill="{{ $lineFill }}" stroke="{{ $p['line'] }}" stroke-width="6"/>
			<text y="14" text-anchor="middle" class="ph" font-size="{{ $g->totalSize }}" fill="{{ $onLine }}">{{ $poster->total }}</text>
			<text y="44" text-anchor="middle" class="ph" font-size="18" fill="{{ $onLine }}" letter-spacing="2">STOPS</text>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('roundel', 'on'), 'anim' => $parts['roundel']])

	<path d="M{{ $lineX }} {{ $lineTop }} V{{ $footY + 50 }}" pathLength="1" stroke-dasharray="1" class="{{ $parts['line']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['line']['delay']) }}" stroke="{{ $p['line'] }}" stroke-width="40" stroke-linecap="round" fill="none"/>
	<path d="M{{ $lineX }} {{ $lineTop }} V{{ $footY + 50 }}" pathLength="1" stroke-dasharray="1" class="{{ $parts['line']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['line']['delay']) }}" stroke="{{ $lineFill }}" stroke-width="28" stroke-linecap="round" fill="none"/>

	@foreach ($poster->featured as $n => $event)
		@php
			['cy' => $cy, 'fs' => $fs, 'lh' => $lh, 'first' => $first, 'meta' => $meta, 'textRight' => $textRight, 'tilt' => $tilt, 'squeeze' => $squeeze] = $g->rows[$n];
			$lines = $event['lines'];
			$L = count($lines);
		@endphp
		@include('posters.partials.extras', ['at' => $plan->at("date-$n", 'behind'), 'anim' => $parts["date-$n"]])
		<g class="{{ $parts["date-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["date-$n"]['delay']) }}">
			<text x="176" y="{{ $cy - 22 }}" text-anchor="end" class="ph" font-size="22" fill="{{ $p['ink'] }}" opacity=".75">{{ $event['dow'] }}</text>
			<text x="176" y="{{ $cy + 26 }}" text-anchor="end" class="ph" font-size="50" fill="{{ $p['ink'] }}" letter-spacing="-2">{{ $event['day'] }}</text>
			<text x="176" y="{{ $cy + 50 }}" text-anchor="end" class="ph" font-size="18" fill="{{ $p['ink'] }}" opacity=".75" letter-spacing="2">{{ $event['month'] }}</text>
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("date-$n", 'on'), 'anim' => $parts["date-$n"]])
		@include('posters.partials.extras', ['at' => $plan->at("stop-$n", 'behind'), 'anim' => $parts["stop-$n"]])
		<g class="{{ $parts["stop-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["stop-$n"]['delay']) }}">
			<circle cx="{{ $lineX }}" cy="{{ $cy }}" r="25" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="8"/>
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("stop-$n", 'on'), 'anim' => $parts["stop-$n"]])
		@include('posters.partials.extras', ['at' => $plan->at("text-$n", 'behind'), 'anim' => $parts["text-$n"]])
		<g class="{{ $parts["text-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["text-$n"]['delay']) }}">
			@foreach ($lines as $k => $line)
			<text x="276" y="{{ $first + $k * $lh }}" class="ph" font-size="{{ $fs }}" fill="{{ $p['ink'] }}" letter-spacing="-1" @if ($squeeze[$k]) textLength="{{ $textRight - 276 }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
			@endforeach
			@if ($meta !== '')
			<text x="278" y="{{ $first + ($L - 1) * $lh + 36 }}" class="pb" font-size="24" fill="{{ $p['ink'] }}" opacity=".75">{{ $meta }}</text>
			@endif
			@if ($event['photo'])
			<g transform="rotate({{ $tilt }} 942 {{ $cy }})">
				<rect x="876" y="{{ $cy - 66 }}" width="132" height="132" rx="10" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4" filter="url(#poster-shadow)"/>
				<image href="{{ $event['photo'] }}" x="882" y="{{ $cy - 60 }}" width="120" height="120" preserveAspectRatio="xMidYMid slice"/>
			</g>
			@endif
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("text-$n", 'on'), 'anim' => $parts["text-$n"]])
	@endforeach

	<g class="pm-ride" style="--ride: {{ $footY - $lineTop - 40 }}px">
		<rect x="{{ $lineX - 24 }}" y="{{ $lineTop - 8 }}" width="48" height="76" rx="16" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="5"/>
		<rect x="{{ $lineX - 14 }}" y="{{ $lineTop + 4 }}" width="28" height="20" rx="5" fill="{{ $lineFill }}"/>
		<circle cx="{{ $lineX - 10 }}" cy="{{ $lineTop + 52 }}" r="4" fill="{{ $p['line'] }}"/>
		<circle cx="{{ $lineX + 10 }}" cy="{{ $lineTop + 52 }}" r="4" fill="{{ $p['line'] }}"/>
	</g>

	@include('posters.partials.extras', ['at' => $plan->at('footer', 'behind'), 'anim' => $parts['footer']])
	<g class="{{ $parts['footer']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['footer']['delay']) }}">
		<rect x="60" y="{{ $footY }}" width="960" height="100" rx="50" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<circle cx="{{ $lineX }}" cy="{{ $footY + 50 }}" r="32" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="9"/>
		<g class="pm-pulse">
			<text x="290" y="{{ $footY + 63 }}" class="ph" font-size="34" fill="{{ $p['footerText'] }}">{{ $g->footText }}</text>
		</g>
		<text x="986" y="{{ $footY + 63 }}" text-anchor="end" class="ph" font-size="34" fill="{{ $p['footerHighlight'] }}">ARCANE.CITY</text>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('footer', 'on'), 'anim' => $parts['footer']])

</svg>
