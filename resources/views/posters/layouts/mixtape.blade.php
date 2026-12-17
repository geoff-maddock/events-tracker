{{-- Mixtape: a J-card with the title, the first event as a cassette (label, flyer, turning reels) and the rest as tape spines stacked under it, with a tape-label footer. --}}
@php
	$g = \App\Services\Posters\PosterLayouts::geometry('mixtape', $poster);
	$parts = $g->parts();
	$plan = \App\Services\Posters\PosterLayouts::extras('mixtape', $poster, $decos ?? [], $g);
	$top = $g->top;
	$footY = $g->footY;
	$first = $poster->featured[0] ?? null;
	[$band, $onBand] = $p['accents'][0];
	$shell = $p['accents'][1][0];
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	@include('posters.partials.extras', ['at' => $plan->at('header', 'behind'), 'anim' => $parts['header']])
	<g class="{{ $parts['header']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['header']['delay']) }}">
		<g transform="rotate({{ $g::HEAD_TILT }} {{ $g::HEAD_CX }} {{ $g::HEAD_CY }})">
			<rect x="{{ $g::HEAD_X }}" y="{{ $g::HEAD_Y }}" width="{{ $g::HEAD_W }}" height="{{ $g::HEAD_H }}" rx="10" fill="{{ $p['panel'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
			<line x1="100" y1="146" x2="980" y2="146" stroke="{{ $p['panelText'] }}" stroke-width="2" stroke-dasharray="6 8" opacity=".35"/>
			<text x="112" y="132" class="ph" font-size="24" fill="{{ $p['highlight'] }}" letter-spacing="4">{{ $g->kicker }}</text>
			@if ($g->range !== '')
			<text x="968" y="132" text-anchor="end" class="ph" font-size="24" fill="{{ $p['highlight'] }}">{{ $g->range }}</text>
			@endif
			<text x="112" y="212" class="ph" font-size="{{ $g->titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-1">{{ $g->title }}</text>
			<path d="M114 226 q 40 -10 80 0 t 80 0 t 80 0 t 80 0 t 80 0" fill="none" stroke="{{ $p['highlight'] }}" stroke-width="5" stroke-linecap="round"/>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('header', 'on'), 'anim' => $parts['header']])

	@if ($first)
	@include('posters.partials.extras', ['at' => $plan->at('cassette', 'behind'), 'anim' => $parts['cassette']])
	<g class="{{ $parts['cassette']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['cassette']['delay']) }}">
		<g transform="translate({{ $g::CASS_X }} {{ $top }})">
			<rect width="{{ $g::CASS_W }}" height="{{ $g::CASS_H }}" rx="34" fill="{{ $shell }}" stroke="{{ $p['line'] }}" stroke-width="6" filter="url(#poster-shadow)"/>
			<rect x="16" y="16" width="868" height="488" rx="24" fill="none" stroke="{{ $p['line'] }}" stroke-width="2" opacity=".3"/>
			@foreach ([[34, 34], [866, 34], [34, 486], [866, 486]] as [$sx, $sy])
			<circle cx="{{ $sx }}" cy="{{ $sy }}" r="9" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="2"/>
			<path d="M{{ $sx - 5 }} {{ $sy }} H{{ $sx + 5 }}" stroke="{{ $p['line'] }}" stroke-width="2"/>
			@endforeach

			<rect x="50" y="36" width="800" height="240" rx="12" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
			<path d="M50 88 V48 a12 12 0 0 1 12 -12 H838 a12 12 0 0 1 12 12 V88 Z" fill="{{ $band }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
			<text x="74" y="72" class="ph" font-size="26" fill="{{ $onBand }}" letter-spacing="3">SIDE A</text>
			<text x="826" y="72" text-anchor="end" class="ph" font-size="26" fill="{{ $onBand }}">{{ $g->date }}</text>
			@foreach ($g->nameYs as $k => $ly)
			<line x1="{{ $g->textLeft }}" y1="{{ $ly + 10 }}" x2="826" y2="{{ $ly + 10 }}" stroke="{{ $p['cardText'] }}" stroke-width="2" opacity=".18"/>
			@endforeach
			@foreach ($first['lines'] as $k => $line)
			<text x="{{ $g->textLeft }}" y="{{ $g->nameYs[$k] }}" class="ph" font-size="{{ $g->nameFs }}" fill="{{ $p['cardText'] }}" letter-spacing="-1" @if ($g->nameSqueeze[$k]) textLength="{{ $g->labelWidth() }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
			@endforeach
			@if ($g->meta !== '')
			<text x="{{ $g->textLeft }}" y="254" class="pb" font-size="{{ $g->metaFs }}" fill="{{ $p['cardText'] }}" opacity=".75" @if ($g->metaSqueeze) textLength="{{ $g->labelWidth() }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $g->meta }}</text>
			@endif
			@if ($first['photo'])
			<rect x="66" y="104" width="154" height="154" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
			<image href="{{ $first['photo'] }}" x="70" y="108" width="146" height="146" preserveAspectRatio="xMidYMid slice"/>
			@endif

			<rect x="210" y="300" width="480" height="132" rx="66" fill="{{ $p['bg'] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
			<circle cx="{{ $g::REEL_LEFT }}" cy="{{ $g::REEL_Y }}" r="60" fill="{{ $p['ink'] }}" opacity=".55"/>
			<circle cx="{{ $g::REEL_RIGHT }}" cy="{{ $g::REEL_Y }}" r="46" fill="{{ $p['ink'] }}" opacity=".55"/>
			<path d="M{{ $g::REEL_LEFT }} {{ $g::REEL_Y + 60 }} H{{ $g::REEL_RIGHT }}" stroke="{{ $p['ink'] }}" stroke-width="4" opacity=".55"/>
			@foreach (['reel-left' => $g::REEL_LEFT, 'reel-right' => $g::REEL_RIGHT] as $reel => $rx)
			<g class="{{ $parts[$reel]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts[$reel]['delay']) }}">
				<circle cx="{{ $rx }}" cy="{{ $g::REEL_Y }}" r="{{ $g::REEL_R }}" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
				<circle cx="{{ $rx }}" cy="{{ $g::REEL_Y }}" r="15" fill="{{ $shell }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
				@foreach ([0, 60, 120, 180, 240, 300] as $a)
				<rect x="{{ $rx - 3 }}" y="{{ $g::REEL_Y - 32 }}" width="6" height="14" rx="2" fill="{{ $p['line'] }}" transform="rotate({{ $a }} {{ $rx }} {{ $g::REEL_Y }})"/>
				@endforeach
			</g>
			@endforeach

			<path d="M180 {{ $g::CASS_H }} L{{ $g::HEAD_COVER_X1 }} {{ $g::HEAD_COVER_Y }} H{{ $g::HEAD_COVER_X2 }} L720 {{ $g::CASS_H }}" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4" stroke-linejoin="round"/>
			<circle cx="300" cy="490" r="10" fill="{{ $p['line'] }}"/>
			<circle cx="600" cy="490" r="10" fill="{{ $p['line'] }}"/>
			<rect x="420" y="476" width="60" height="26" rx="4" fill="none" stroke="{{ $p['line'] }}" stroke-width="3"/>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('cassette', 'on'), 'anim' => $parts['cassette']])
	@endif

	@foreach ($g->spines as $n => $spine)
		@php
			$event = $poster->featured[$n];
			['y' => $sy, 'cy' => $cy, 'h' => $sh, 'tilt' => $tilt] = $spine;
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
		@endphp
		@include('posters.partials.extras', ['at' => $plan->at("spine-$n", 'behind'), 'anim' => $parts["spine-$n"]])
		<g class="{{ $parts["spine-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["spine-$n"]['delay']) }}">
			<g transform="rotate({{ $tilt }} 540 {{ $cy }})">
				<rect x="{{ $g::CASS_X }}" y="{{ $sy }}" width="{{ $g::CASS_W }}" height="{{ $sh }}" rx="8" fill="{{ $fill }}" stroke="{{ $p['line'] }}" stroke-width="4" filter="url(#poster-shadow)"/>
				<rect x="{{ $g::CASS_X }}" y="{{ $sy }}" width="150" height="{{ $sh }}" rx="8" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
				<text x="136" y="{{ $cy + 17 }}" text-anchor="middle" class="ph" font-size="46" fill="{{ $p['cardText'] }}" letter-spacing="-2">{{ $event['day'] }}</text>
				<text x="206" y="{{ $cy - 5 }}" text-anchor="middle" class="ph" font-size="20" fill="{{ $p['cardText'] }}">{{ mb_strtoupper($event['dow']) }}</text>
				<text x="206" y="{{ $cy + 21 }}" text-anchor="middle" class="ph" font-size="20" fill="{{ $p['cardText'] }}">{{ mb_strtoupper($event['month']) }}</text>
				<text x="262" y="{{ $spine['nameY'] }}" class="ph" font-size="{{ $spine['fs'] }}" fill="{{ $onFill }}" @if ($spine['squeeze']) textLength="{{ $g->spineWidth() }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $spine['name'] }}</text>
				@if ($spine['meta'] !== '')
				<text x="264" y="{{ $spine['metaY'] }}" class="pb" font-size="{{ $spine['metaFs'] }}" fill="{{ $onFill }}" opacity=".85" @if ($spine['metaSqueeze']) textLength="{{ $g->spineWidth() }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $spine['meta'] }}</text>
				@endif
				<path d="M934 {{ $sy + 8 }} V{{ $sy + $sh - 8 }}" stroke="{{ $onFill }}" stroke-width="3" opacity=".5"/>
				<circle cx="{{ $g::SPINE_HUB_X }}" cy="{{ $cy }}" r="13" fill="none" stroke="{{ $onFill }}" stroke-width="4"/>
				<circle cx="{{ $g::SPINE_HUB_X }}" cy="{{ $cy }}" r="4" fill="{{ $onFill }}"/>
			</g>
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("spine-$n", 'on'), 'anim' => $parts["spine-$n"]])
	@endforeach

	@include('posters.partials.extras', ['at' => $plan->at('footer', 'behind'), 'anim' => $parts['footer']])
	<g class="{{ $parts['footer']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['footer']['delay']) }}">
		<rect x="60" y="{{ $footY }}" width="960" height="100" rx="16" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<rect x="84" y="{{ $footY + 18 }}" width="600" height="64" rx="8" fill="none" stroke="{{ $p['footerText'] }}" stroke-width="3" stroke-dasharray="12 8" opacity=".55"/>
		<g class="pm-pulse">
			<text x="110" y="{{ $footY + 63 }}" class="ph" font-size="34" fill="{{ $p['footerText'] }}">{{ $g->footText }}</text>
		</g>
		<text x="990" y="{{ $footY + 63 }}" text-anchor="end" class="ph" font-size="34" fill="{{ $p['footerHighlight'] }}">{{ $g->footRight }}</text>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('footer', 'on'), 'anim' => $parts['footer']])

</svg>
