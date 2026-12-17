{{-- Marquee: a lit-up theatre sign with the title, a letterboard with a line per event, and the box office. --}}
@php
	$g = \App\Services\Posters\PosterLayouts::geometry('marquee', $poster);
	$parts = $g->parts();
	$plan = \App\Services\Posters\PosterLayouts::extras('marquee', $poster, $decos ?? [], $g);
	$count = $g->count;
	$rowH = $g->rowH;
	$pad = $g->pad;
	$boardH = $g->boardH;
	$boardY = $g->boardY;
	$footY = $g->footY;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	@include('posters.partials.extras', ['at' => $plan->at('sign', 'behind'), 'anim' => $parts['sign']])
	<g class="{{ $parts['sign']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['sign']['delay']) }}">
		<rect x="{{ $g::SIGN_X }}" y="{{ $g::SIGN_Y }}" width="{{ $g::SIGN_W }}" height="{{ $g::SIGN_H }}" rx="22" fill="{{ $p['panel'] }}" stroke="{{ $p['line'] }}" stroke-width="6" filter="url(#poster-shadow)"/>
		<rect x="114" y="92" width="852" height="188" rx="12" fill="none" stroke="{{ $p['highlight'] }}" stroke-width="3" opacity=".6"/>
		@foreach ($g->bulbs as $i => [$bx, $by])
		<g class="pm-blink" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($i % 4 < 2 ? 0 : 0.5) }}">
			<circle cx="{{ $bx }}" cy="{{ $by }}" r="11" fill="{{ $p['highlight'] }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
		</g>
		@endforeach
		<text x="540" y="138" text-anchor="middle" class="ph" font-size="28" fill="{{ $p['highlight'] }}" letter-spacing="8">{{ $g->kicker }}</text>
		<text x="540" y="{{ $g->titleY }}" text-anchor="middle" class="ph" font-size="{{ $g->titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $g->title }}</text>
		@if ($g->range !== '')
		<text x="540" y="266" text-anchor="middle" class="ph" font-size="26" fill="{{ $p['highlight'] }}" letter-spacing="4">{{ $g->range }}</text>
		@endif
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('sign', 'on'), 'anim' => $parts['sign']])

	@include('posters.partials.extras', ['at' => $plan->at('board', 'behind'), 'anim' => $parts['board']])
	<g class="{{ $parts['board']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['board']['delay']) }}">
		<rect x="60" y="{{ $boardY }}" width="960" height="{{ $boardH }}" rx="16" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		@for ($gy = $boardY + 22; $gy < $boardY + $boardH - 10; $gy += 30)
		<line x1="76" y1="{{ $gy }}" x2="1004" y2="{{ $gy }}" stroke="{{ $p['cardText'] }}" stroke-width="2" opacity=".07"/>
		@endfor
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('board', 'on'), 'anim' => $parts['board']])

	@foreach ($poster->featured as $n => $event)
		@php
			['y' => $y, 'fs' => $fs, 'ys' => $ys, 'meta' => $meta, 'metaY' => $metaY, 'textRight' => $textRight, 'squeeze' => $squeeze] = $g->rows[$n];
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
			$lines = $event['lines'];
		@endphp
		@include('posters.partials.extras', ['at' => $plan->at("card-$n", 'behind'), 'anim' => $parts["card-$n"]])
		<g class="{{ $parts["card-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["card-$n"]['delay']) }}">
			@include('posters.partials.extras', ['at' => $plan->at("date-$n", 'behind'), 'anim' => $parts["date-$n"]])
			<g transform="translate(0 {{ $y }})">
				<g class="{{ $parts["date-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["date-$n"]['delay']) }}">
					<rect x="90" y="6" width="124" height="118" rx="12" fill="{{ $fill }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
					<text x="152" y="42" text-anchor="middle" class="ph" font-size="24" fill="{{ $onFill }}">{{ $event['dow'] }}</text>
					<text x="152" y="104" text-anchor="middle" class="ph" font-size="58" fill="{{ $onFill }}" letter-spacing="-2">{{ $event['day'] }}</text>
				</g>
				@foreach ($lines as $k => $line)
				<text x="244" y="{{ $ys[$k] }}" class="ph" font-size="{{ $fs }}" fill="{{ $p['cardText'] }}" letter-spacing="1" @if ($squeeze[$k]) textLength="{{ $textRight - 244 }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
				@endforeach
				@if ($meta !== '')
				<text x="246" y="{{ $metaY }}" class="pb" font-size="22" fill="{{ $p['cardText'] }}" opacity=".7">{{ $event['month'] }} {{ $event['day'] }}  ·  {{ $meta }}</text>
				@endif
				@if ($event['photo'])
				<rect x="868" y="4" width="124" height="124" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
				<image href="{{ $event['photo'] }}" x="872" y="8" width="116" height="116" preserveAspectRatio="xMidYMid slice"/>
				@endif
				@if ($n < $count - 1)
				<line x1="90" y1="{{ $rowH - 6 - $pad }}" x2="990" y2="{{ $rowH - 6 - $pad }}" stroke="{{ $p['cardText'] }}" stroke-width="3" stroke-dasharray="4 10" opacity=".25"/>
				@endif
			</g>
			@include('posters.partials.extras', ['at' => $plan->at("date-$n", 'on'), 'anim' => $parts["date-$n"]])
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("card-$n", 'on'), 'anim' => $parts["card-$n"]])
	@endforeach

	@include('posters.partials.extras', ['at' => $plan->at('footer', 'behind'), 'anim' => $parts['footer']])
	<g class="{{ $parts['footer']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['footer']['delay']) }}">
		<rect x="60" y="{{ $footY }}" width="960" height="100" rx="16" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<g class="pm-pulse">
			<text x="100" y="{{ $footY + 64 }}" class="ph" font-size="36" fill="{{ $p['footerText'] }}">{{ $g->footText }}</text>
		</g>
		<text x="980" y="{{ $footY + 64 }}" text-anchor="end" class="ph" font-size="36" fill="{{ $p['footerHighlight'] }}">ARCANE.CITY</text>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('footer', 'on'), 'anim' => $parts['footer']])

</svg>
