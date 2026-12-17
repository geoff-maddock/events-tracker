{{-- The poster's ground: its colour, its texture and the offset shadow every layout uses. --}}
<defs>
	@switch($p['pattern'])
		@case('halftone')
		<pattern id="poster-texture" width="14" height="14" patternUnits="userSpaceOnUse"><circle cx="4" cy="4" r="3" fill="{{ $p['ink'] }}" opacity=".12"/></pattern>
		@break
		@case('grid')
		<pattern id="poster-texture" width="54" height="54" patternUnits="userSpaceOnUse"><path d="M54 0H0V54" fill="none" stroke="{{ $p['ink'] }}" stroke-width="1.5" opacity=".1"/></pattern>
		@break
		@case('stripes')
		<pattern id="poster-texture" width="40" height="40" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="18" height="40" fill="{{ $p['ink'] }}" opacity=".06"/></pattern>
		@break
		@case('lines')
		<pattern id="poster-texture" width="18" height="18" patternUnits="userSpaceOnUse"><path d="M0 17H18" stroke="{{ $p['ink'] }}" stroke-width="1.5" opacity=".08"/></pattern>
		@break
		@case('speckle')
		<pattern id="poster-texture" width="120" height="120" patternUnits="userSpaceOnUse">
			@foreach ([[12, 18, 1.6], [64, 9, 1], [101, 40, 2], [33, 70, 1.2], [80, 88, 1.8], [8, 104, 1], [55, 112, 1.4], [112, 75, 1]] as [$cx, $cy, $r])
			<circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $r }}" fill="{{ $p['ink'] }}" opacity=".18"/>
			@endforeach
		</pattern>
		@break
		@default
		<pattern id="poster-texture" width="22" height="22" patternUnits="userSpaceOnUse"><circle cx="3" cy="3" r="2.2" fill="{{ $p['ink'] }}" opacity=".09"/></pattern>
	@endswitch
	@foreach ($p['gradients'] as $part => [$from, $to, $direction])
	@php $v = \App\Services\Posters\PosterPalettes::gradientVector($direction); @endphp
	@if ($part === 'bg')
	<linearGradient id="{{ \App\Services\Posters\PosterPalettes::gradientId($part) }}" gradientUnits="userSpaceOnUse" x1="{{ $v['x1'] * 1080 }}" y1="{{ $v['y1'] * 1350 }}" x2="{{ $v['x2'] * 1080 }}" y2="{{ $v['y2'] * 1350 }}">
	@else
	<linearGradient id="{{ \App\Services\Posters\PosterPalettes::gradientId($part) }}" x1="{{ $v['x1'] }}" y1="{{ $v['y1'] }}" x2="{{ $v['x2'] }}" y2="{{ $v['y2'] }}">
	@endif<stop offset="0" stop-color="{{ $from }}"/><stop offset="1" stop-color="{{ $to }}"/></linearGradient>
	@endforeach
	<filter id="poster-shadow" x="-20%" y="-20%" width="140%" height="140%">
		<feDropShadow dx="7" dy="8" stdDeviation="0" flood-color="{{ $p['shadow'] }}" flood-opacity="1"/>
	</filter>
</defs>
<style>
	.ph { font-family: 'Arial Black', 'Archivo Black', Impact, 'Helvetica Neue', sans-serif; font-weight: 900; }
	.pb { font-family: 'Helvetica Neue', Arial, sans-serif; font-weight: 700; }
	.pt { font-family: 'Courier New', Courier, monospace; font-weight: 700; }
</style>
<rect width="1080" height="1350" fill="{{ $p['bg'] }}"/>
<rect width="1080" height="1350" fill="url(#poster-texture)"/>
