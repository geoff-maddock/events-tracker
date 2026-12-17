{{-- Lineup: a festival bill. The title huge across the top, then each event's name centred, biggest first, with a date badge to its left, a star between rows and the headliner's flyer beside its name. --}}
@php
	$g = \App\Services\Posters\PosterLayouts::geometry('lineup', $poster);
	$parts = $g->parts();
	$plan = \App\Services\Posters\PosterLayouts::extras('lineup', $poster, $decos ?? [], $g);
	$footY = $g->footY;
	$star = fn (float $cx, float $cy, float $r) => 'M'.implode(' L', array_map(fn ($i) => round($cx + ($i % 2 ? $r * 0.45 : $r) * sin(M_PI * $i / 5), 1).' '.round($cy - ($i % 2 ? $r * 0.45 : $r) * cos(M_PI * $i / 5), 1), range(0, 9))).' Z';
	$kickerHalf = intdiv(mb_strlen($g->kicker) * 25, 2);
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	@include('posters.partials.extras', ['at' => $plan->at('header', 'behind'), 'anim' => $parts['header']])
	<g class="{{ $parts['header']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['header']['delay']) }}">
		<rect x="{{ $g::HEAD_X }}" y="{{ $g::HEAD_Y }}" width="{{ $g::HEAD_W }}" height="{{ $g::HEAD_H }}" rx="20" fill="{{ $p['panel'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<rect x="{{ $g::HEAD_X + 14 }}" y="{{ $g::HEAD_Y + 14 }}" width="{{ $g::HEAD_W - 28 }}" height="{{ $g::HEAD_H - 28 }}" rx="12" fill="none" stroke="{{ $p['highlight'] }}" stroke-width="2" stroke-dasharray="2 10" stroke-linecap="round" opacity=".7"/>
		<path d="{{ $star(540 - $kickerHalf - 30, 113, 12) }}" fill="{{ $p['highlight'] }}"/>
		<path d="{{ $star(540 + $kickerHalf + 30, 113, 12) }}" fill="{{ $p['highlight'] }}"/>
		<text x="540" y="122" text-anchor="middle" class="ph" font-size="24" fill="{{ $p['highlight'] }}" letter-spacing="6">{{ $g->kicker }}</text>
		<text x="540" y="{{ $g->titleY }}" text-anchor="middle" class="ph" font-size="{{ $g->titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-3">{{ $g->title }}</text>
		@if ($g->range !== '')
		<text x="540" y="298" text-anchor="middle" class="ph" font-size="28" fill="{{ $p['highlight'] }}" letter-spacing="2">{{ $g->range }}</text>
		@endif
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('header', 'on'), 'anim' => $parts['header']])

	@foreach ($poster->featured as $n => $event)
		@php
			$row = $g->rows[$n];
			$b = $row['badge'];
			$bx = $b['x'] + intdiv($b['size'], 2);
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
			$part = $parts[$g->part($n)];
		@endphp
		@if (isset($g->dividers[$n]))
		@php $d = $g->dividers[$n]; @endphp
		@include('posters.partials.extras', ['at' => $plan->at("divider-$n", 'behind'), 'anim' => $parts["divider-$n"]])
		<g class="{{ $parts["divider-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["divider-$n"]['delay']) }}">
			<path d="M{{ $d['x'] - 90 }} {{ $d['y'] }} H{{ $d['x'] - 24 }} M{{ $d['x'] + 24 }} {{ $d['y'] }} H{{ $d['x'] + 90 }}" stroke="{{ $p['highlight'] }}" stroke-width="4" stroke-linecap="round"/>
			<path d="{{ $star($d['x'], $d['y'], 13) }}" fill="{{ $p['highlight'] }}" stroke="{{ $p['line'] }}" stroke-width="2" stroke-linejoin="round"/>
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("divider-$n", 'on'), 'anim' => $parts["divider-$n"]])
		@endif
		@include('posters.partials.extras', ['at' => $plan->at($g->part($n), 'behind'), 'anim' => $part])
		<g class="{{ $part['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($part['delay']) }}">
			@if ($n === 0 && $g->photo)
			<g transform="rotate({{ $g::PHOTO_TILT }} {{ $g->photo['cx'] }} {{ $g->photo['cy'] }})">
				<rect x="{{ $g->photo['x'] - 10 }}" y="{{ $g->photo['y'] - 10 }}" width="{{ $g->photoSize + 20 }}" height="{{ $g->photoSize + 20 }}" rx="6" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4" filter="url(#poster-shadow)"/>
				<image href="{{ $event['photo'] }}" x="{{ $g->photo['x'] }}" y="{{ $g->photo['y'] }}" width="{{ $g->photoSize }}" height="{{ $g->photoSize }}" preserveAspectRatio="xMidYMid slice"/>
			</g>
			@endif
			<rect x="{{ $b['x'] }}" y="{{ $b['y'] }}" width="{{ $b['size'] }}" height="{{ $b['size'] }}" rx="16" fill="{{ $fill }}" stroke="{{ $p['line'] }}" stroke-width="4" filter="url(#poster-shadow)"/>
			<text x="{{ $bx }}" y="{{ $b['dowY'] }}" text-anchor="middle" class="ph" font-size="{{ $b['small'] }}" fill="{{ $onFill }}">{{ mb_strtoupper($event['dow']) }}</text>
			<text x="{{ $bx }}" y="{{ $b['dayY'] }}" text-anchor="middle" class="ph" font-size="{{ $b['big'] }}" fill="{{ $onFill }}" letter-spacing="-2">{{ $event['day'] }}</text>
			<text x="{{ $bx }}" y="{{ $b['monthY'] }}" text-anchor="middle" class="ph" font-size="{{ $b['small'] }}" fill="{{ $onFill }}">{{ mb_strtoupper($event['month']) }}</text>
			@foreach ($row['lines'] as $k => $line)
			<text x="{{ $row['cx'] }}" y="{{ $row['first'] + $k * $row['lh'] }}" text-anchor="middle" class="ph" font-size="{{ $row['fs'] }}" fill="{{ $p['ink'] }}" letter-spacing="-1">{{ $line }}</text>
			@endforeach
			@if ($row['meta'] !== '')
			<text x="{{ $row['cx'] }}" y="{{ $row['metaY'] }}" text-anchor="middle" class="pb" font-size="{{ $row['metaFs'] }}" fill="{{ $p['ink'] }}" opacity=".75" @if ($row['metaSqueeze']) textLength="{{ $row['width'] }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $row['meta'] }}</text>
			@endif
		</g>
		@include('posters.partials.extras', ['at' => $plan->at($g->part($n), 'on'), 'anim' => $part])
	@endforeach

	@include('posters.partials.extras', ['at' => $plan->at('footer', 'behind'), 'anim' => $parts['footer']])
	<g class="{{ $parts['footer']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['footer']['delay']) }}">
		<rect x="60" y="{{ $footY }}" width="960" height="100" rx="50" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<g class="pm-blink">
			@foreach ($g::FOOT_STARS as $sx)
			<path d="{{ $star($sx, $footY + 50, 18) }}" fill="{{ $p['footerHighlight'] }}"/>
			@endforeach
		</g>
		<text x="540" y="{{ $footY + 64 }}" text-anchor="middle" class="ph" font-size="38" fill="{{ $p['footerText'] }}">{{ $g->footText }}<tspan fill="{{ $p['footerHighlight'] }}">{{ $g->footLink }}</tspan></text>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('footer', 'on'), 'anim' => $parts['footer']])

</svg>
