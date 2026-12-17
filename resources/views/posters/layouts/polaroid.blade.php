{{-- Polaroid wall: a taped-up title, an instant photo per event (flyer, a date sticker, the name written under it) and a taped strip at the bottom. --}}
@php
	$g = \App\Services\Posters\PosterLayouts::geometry('polaroid', $poster);
	$parts = $g->parts();
	$plan = \App\Services\Posters\PosterLayouts::extras('polaroid', $poster, $decos ?? [], $g);
	$w = $g::W;
	$h = $g::H;
	$paper = '#fbfaf5';
	$pen = '#1d1d1f';
	$footY = $g->footY;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	@include('posters.partials.extras', ['at' => $plan->at('header', 'behind'), 'anim' => $parts['header']])
	<g class="{{ $parts['header']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['header']['delay']) }}">
		<g transform="rotate({{ $g::HEADER_TILT }} 540 150)">
			<rect x="70" y="52" width="940" height="196" fill="{{ $p['panel'] }}" stroke="{{ $p['line'] }}" stroke-width="4" filter="url(#poster-shadow)"/>
			<rect x="40" y="40" width="120" height="36" fill="#ffffff" opacity=".5" transform="rotate(-24 100 58)"/>
			<rect x="920" y="40" width="120" height="36" fill="#ffffff" opacity=".5" transform="rotate(24 980 58)"/>
			<text x="110" y="122" class="ph" font-size="30" fill="{{ $p['highlight'] }}" letter-spacing="6">{{ $g->kicker }}</text>
			<text x="106" y="{{ $g->titleY }}" class="ph" font-size="{{ $g->titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $g->title }}</text>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('header', 'on'), 'anim' => $parts['header']])
	@if ($g->range !== '')
	@include('posters.partials.extras', ['at' => $plan->at('range', 'behind'), 'anim' => $parts['range']])
	<g class="{{ $parts['range']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['range']['delay']) }}">
		<g transform="translate(830 262) rotate({{ $g::RANGE_TILT }})">
			<rect x="-160" y="-30" width="320" height="60" fill="{{ $p['accents'][1][0] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
			<text y="12" text-anchor="middle" class="ph" font-size="{{ $g->rangeSize }}" fill="{{ $p['accents'][1][1] }}">{{ $g->range }}</text>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('range', 'on'), 'anim' => $parts['range']])
	@endif

	@foreach ($poster->featured as $n => $event)
		@php
			$card = $g->cards[$n];
			['nameTop' => $nameTop, 'meta' => $meta, 'squeeze' => $squeeze] = $card;
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
			$lines = $event['lines'];
		@endphp
		@include('posters.partials.extras', ['at' => $plan->at("photo-$n", 'behind'), 'anim' => $parts["photo-$n"]])
		<g class="{{ $parts["photo-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["photo-$n"]['delay']) }}">
			<g transform="translate({{ $card['x'] }} {{ $card['y'] }}) rotate({{ $card['tilt'] }} 155 200)">
				<rect width="{{ $w }}" height="{{ $h }}" fill="{{ $paper }}" stroke="{{ $p['line'] }}" stroke-width="3" filter="url(#poster-shadow)"/>
				@if ($event['photo'])
				<rect x="15" y="15" width="280" height="250" fill="#2b2b2b"/>
				<image href="{{ $event['photo'] }}" x="15" y="15" width="280" height="250" preserveAspectRatio="xMidYMid slice"/>
				@else
				<rect x="15" y="15" width="280" height="250" fill="{{ $fill }}"/>
				<text x="155" y="150" text-anchor="middle" class="ph" font-size="84" fill="{{ $onFill }}" letter-spacing="-3">{{ $event['day'] }}</text>
				<text x="155" y="200" text-anchor="middle" class="ph" font-size="30" fill="{{ $onFill }}" letter-spacing="4">{{ $event['month'] }}</text>
				@endif
				<rect x="15" y="15" width="280" height="250" fill="none" stroke="{{ $pen }}" stroke-width="2" opacity=".25"/>
				@foreach ($lines as $k => $line)
				<text x="17" y="{{ $nameTop + $k * 26 }}" class="ph" font-size="22" fill="{{ $pen }}" @if ($squeeze[$k]) textLength="276" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
				@endforeach
				@if ($meta !== '')
				<text x="18" y="386" class="pb" font-size="17" fill="{{ $pen }}" opacity=".7">{{ $meta }}</text>
				@endif
				<rect x="100" y="-18" width="110" height="34" fill="{{ $p['highlight'] }}" opacity=".6" transform="rotate({{ $n % 2 === 0 ? -5 : 4 }} 155 -1)"/>
			</g>
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("photo-$n", 'on'), 'anim' => $parts["photo-$n"]])
		@include('posters.partials.extras', ['at' => $plan->at("date-$n", 'behind'), 'anim' => $parts["date-$n"]])
		<g class="{{ $parts["date-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["date-$n"]['delay']) }}">
			<g transform="translate({{ $card['x'] + 268 }} {{ $card['y'] + 36 }}) rotate({{ $card['stickerTilt'] }})">
				<circle r="40" fill="{{ $fill }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
				<text y="-6" text-anchor="middle" class="ph" font-size="17" fill="{{ $onFill }}">{{ $event['dow'] }}</text>
				<text y="24" text-anchor="middle" class="ph" font-size="32" fill="{{ $onFill }}" letter-spacing="-1">{{ $event['day'] }}</text>
			</g>
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("date-$n", 'on'), 'anim' => $parts["date-$n"]])
	@endforeach

	@include('posters.partials.extras', ['at' => $plan->at('footer', 'behind'), 'anim' => $parts['footer']])
	<g class="{{ $parts['footer']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['footer']['delay']) }}">
		<g transform="rotate({{ $g::FOOTER_TILT }} 540 {{ $footY + 50 }})">
			<rect x="130" y="{{ $footY }}" width="820" height="100" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="4" filter="url(#poster-shadow)"/>
			<rect x="480" y="{{ $footY - 18 }}" width="120" height="34" fill="#ffffff" opacity=".5" transform="rotate(-3 540 {{ $footY }})"/>
			<g class="pm-pulse">
				<text x="166" y="{{ $footY + 64 }}" class="ph" font-size="36" fill="{{ $p['footerText'] }}">{{ $g->footText }}</text>
			</g>
			<text x="914" y="{{ $footY + 64 }}" text-anchor="end" class="ph" font-size="36" fill="{{ $p['footerHighlight'] }}">ARCANE.CITY</text>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('footer', 'on'), 'anim' => $parts['footer']])

</svg>
