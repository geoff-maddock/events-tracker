{{-- Ticket stubs: a box-office header with a date stamp, a ticket per event (date on the stub, flyer on the end) and a closing ticket. --}}
@php
	$g = \App\Services\Posters\PosterLayouts::geometry('tickets', $poster);
	$parts = $g->parts();
	$plan = \App\Services\Posters\PosterLayouts::extras('tickets', $poster, $decos ?? [], $g);
	$footY = $g->footY;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	@include('posters.partials.extras', ['at' => $plan->at('header', 'behind'), 'anim' => $parts['header']])
	<g class="{{ $parts['header']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['header']['delay']) }}">
		<g transform="rotate({{ $g::HEADER_TILT }} 540 150)">
			<rect x="60" y="56" width="960" height="190" rx="18" fill="{{ $p['panel'] }}" filter="url(#poster-shadow)"/>
			<text x="100" y="118" class="ph" font-size="32" fill="{{ $p['highlight'] }}" letter-spacing="6">{{ $g->kicker }}</text>
			<text x="96" y="{{ $g->titleY }}" class="ph" font-size="{{ $g->titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $g->title }}</text>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('header', 'on'), 'anim' => $parts['header']])

	@if ($g->stamp !== '')
	@include('posters.partials.extras', ['at' => $plan->at('badge', 'behind'), 'anim' => $parts['badge']])
	<g class="{{ $parts['badge']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['badge']['delay']) }}">
		<g transform="translate(860 150) rotate({{ $g::STAMP_TILT }})">
			<rect x="-130" y="-52" width="260" height="104" rx="10" fill="none" stroke="{{ $p['highlight'] }}" stroke-width="6" stroke-dasharray="18 6"/>
			<text y="14" text-anchor="middle" class="ph" font-size="{{ $g->stampSize }}" fill="{{ $p['highlight'] }}">{{ $g->stamp }}</text>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('badge', 'on'), 'anim' => $parts['badge']])
	@endif

	@foreach ($poster->featured as $n => $event)
		@php
			['y' => $y, 'tilt' => $tilt, 'fs' => $fs, 'ys' => $ys, 'meta' => $meta, 'textRight' => $textRight, 'squeeze' => $squeeze] = $g->rows[$n];
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
			$lines = $event['lines'];
		@endphp
		@include('posters.partials.extras', ['at' => $plan->at("card-$n", 'behind'), 'anim' => $parts["card-$n"]])
		<g class="{{ $parts["card-$n"]['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts["card-$n"]['delay']) }}">
			<g transform="translate(60 {{ $y }}) rotate({{ $tilt }} 480 75)">
				<g filter="url(#poster-shadow)">
					<rect width="960" height="150" rx="14" fill="{{ $p['card'] }}"/>
				</g>
				<path d="{{ $g::STUB }}" fill="{{ $fill }}"/>
				<rect width="960" height="150" rx="14" fill="none" stroke="{{ $p['line'] }}" stroke-width="4"/>
				<line x1="200" y1="20" x2="200" y2="130" stroke="{{ $p['line'] }}" stroke-width="3" stroke-dasharray="6 8"/>
				<circle cx="200" cy="0" r="14" fill="{{ $p['bg'] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
				<circle cx="200" cy="150" r="14" fill="{{ $p['bg'] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
				<text x="100" y="44" text-anchor="middle" class="ph" font-size="26" fill="{{ $onFill }}">{{ $event['dow'] }}</text>
				<text x="100" y="110" text-anchor="middle" class="ph" font-size="66" fill="{{ $onFill }}" letter-spacing="-2">{{ $event['day'] }}</text>
				<text x="100" y="136" text-anchor="middle" class="ph" font-size="20" fill="{{ $onFill }}" letter-spacing="3">{{ $event['month'] }}</text>
				<text x="232" y="34" class="pb" font-size="16" fill="{{ $p['cardText'] }}" opacity=".55" letter-spacing="4">ADMIT ONE · No. {{ str_pad((string) ($n + 1), 3, '0', STR_PAD_LEFT) }}</text>
				@foreach ($lines as $k => $line)
				<text x="232" y="{{ $ys[$k] }}" class="ph" font-size="{{ $fs }}" fill="{{ $p['cardText'] }}" letter-spacing="-1" @if ($squeeze[$k]) textLength="{{ $textRight - 232 }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
				@endforeach
				@if ($meta !== '')
				<text x="232" y="138" class="pb" font-size="20" fill="{{ $p['cardText'] }}" opacity=".75">{{ $meta }}</text>
				@endif
				@if ($event['photo'])
				<rect x="818" y="13" width="124" height="124" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
				<image href="{{ $event['photo'] }}" x="822" y="17" width="116" height="116" preserveAspectRatio="xMidYMid slice"/>
				@endif
			</g>
		</g>
		@include('posters.partials.extras', ['at' => $plan->at("card-$n", 'on'), 'anim' => $parts["card-$n"]])
	@endforeach

	@include('posters.partials.extras', ['at' => $plan->at('footer', 'behind'), 'anim' => $parts['footer']])
	<g class="{{ $parts['footer']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['footer']['delay']) }}">
		<g transform="rotate({{ $g::FOOTER_TILT }} 540 {{ $footY + 55 }})">
			<g filter="url(#poster-shadow)">
				<rect x="60" y="{{ $footY }}" width="960" height="110" rx="14" fill="{{ $p['footer'] }}"/>
			</g>
			<rect x="60" y="{{ $footY }}" width="960" height="110" rx="14" fill="none" stroke="{{ $p['line'] }}" stroke-width="4"/>
			<line x1="260" y1="{{ $footY + 18 }}" x2="260" y2="{{ $footY + 92 }}" stroke="{{ $p['footerText'] }}" stroke-width="3" stroke-dasharray="6 8"/>
			<g class="pm-pulse">
				<text x="160" y="{{ $footY + 70 }}" text-anchor="middle" class="ph" font-size="40" fill="{{ $p['footerText'] }}">{{ $g->footCount }}</text>
			</g>
			<text x="296" y="{{ $footY + 68 }}" class="ph" font-size="36" fill="{{ $p['footerText'] }}">{{ $g->footText }}</text>
			<text x="980" y="{{ $footY + 68 }}" text-anchor="end" class="ph" font-size="36" fill="{{ $p['footerHighlight'] }}">ARCANE.CITY</text>
		</g>
	</g>
	@include('posters.partials.extras', ['at' => $plan->at('footer', 'on'), 'anim' => $parts['footer']])

</svg>
