{{-- Receipt: a till receipt of the list, one item per event, totalled, with a barcode and a stamp. No photos. --}}
@php
	$rows = [];
	$y = 0;
	$add = function (float $gap, array $row) use (&$rows, &$y) {
		$y += $gap;
		$rows[] = $row + ['y' => $y];
	};
	$add(70, ['t' => 'brand', 'text' => 'ARCANE.CITY']);
	$add(42, ['t' => 'center', 'text' => mb_strtoupper($poster->kicker), 'size' => 24]);
	$add(36, ['t' => 'center', 'text' => '*** ' . \Illuminate\Support\Str::limit(mb_strtoupper($poster->title), 26) . ' ***', 'size' => 28]);
	if ($poster->range !== '') {
		$add(32, ['t' => 'center', 'text' => mb_strtoupper($poster->range), 'size' => 24]);
	}
	$add(26, ['t' => 'rule']);
	foreach ($poster->featured as $n => $event) {
		$add(40, ['t' => 'item', 'n' => $n, 'left' => $event['dow'] . ' ' . $event['month'] . ' ' . $event['day'], 'right' => $event['time'] ?? '']);
		foreach ($event['lines'] as $line) {
			$add(34, ['t' => 'name', 'text' => $line]);
		}
		$at = implode(' · ', array_filter([$event['venue'] ? '@ ' . mb_strtoupper($event['venue']) : null, $event['age']]));
		if ($at !== '') {
			$add(30, ['t' => 'small', 'text' => \Illuminate\Support\Str::limit($at, 40)]);
		}
		$add(10, ['t' => 'gap']);
	}
	$add(18, ['t' => 'rule']);
	$add(38, ['t' => 'pair', 'left' => 'ON THIS LIST', 'right' => (string) $poster->total]);
	$add(32, ['t' => 'pair', 'left' => 'SHOWN HERE', 'right' => (string) count($poster->featured)]);
	$add(32, ['t' => 'pair', 'left' => 'MORE AT ARCANE.CITY', 'right' => '+' . $poster->more]);
	$add(22, ['t' => 'rule']);
	$add(46, ['t' => 'total', 'left' => 'TOTAL', 'right' => $poster->total . ' TO DO']);
	$add(26, ['t' => 'barcode']);
	$add(108, ['t' => 'center', 'text' => 'THANK YOU · SEE YOU OUT THERE', 'size' => 22]);
	$paperH = $y + 50;

	// fit the paper on the poster: never taller than 1250, kept centred
	$scale = min(1, 1250 / $paperH);
	$paperW = 800;
	$offsetX = (1080 - $paperW * $scale) / 2;
	$offsetY = (1350 - $paperH * $scale) / 2;

	// a zigzag torn edge along the bottom
	$points = [];
	for ($x = $paperW; $x >= 0; $x -= 24) {
		$points[] = $x . ',' . ($paperH + (intdiv($x, 24) % 2 === 0 ? 0 : 14));
	}
	$paper = 'M0,0 H' . $paperW . ' V' . $paperH . ' L' . implode(' L', $points) . ' Z';

	// a barcode drawn from the list itself, so each poster's differs
	$seed = crc32($poster->title . '|' . implode(',', array_column($poster->featured, 'id')));
	$bars = [];
	$bx = 0;
	while ($bx < 600) {
		$seed = ($seed * 1103515245 + 12345) & 0x7fffffff;
		$w = 2 + ($seed >> 16) % 7;
		if (($seed >> 8) % 3 !== 0) {
			$bars[] = [$bx, $w];
		}
		$bx += $w + 2;
	}
	$ink = $p['cardText'];
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	<g transform="translate({{ round($offsetX, 1) }} {{ round($offsetY, 1) }}) scale({{ round($scale, 4) }})">
		<g class="pm-print" style="animation-delay: .1s">
			<g transform="rotate(-0.5 {{ $paperW / 2 }} {{ $paperH / 2 }})">
				<path d="{{ $paper }}" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4" filter="url(#poster-shadow)"/>
				@foreach ($rows as $row)
					@switch($row['t'])
						@case('brand')
						<text x="{{ $paperW / 2 }}" y="{{ $row['y'] }}" text-anchor="middle" class="ph" font-size="52" fill="{{ $ink }}" letter-spacing="2">{{ $row['text'] }}</text>
						@break
						@case('center')
						<text x="{{ $paperW / 2 }}" y="{{ $row['y'] }}" text-anchor="middle" class="pt" font-size="{{ $row['size'] }}" fill="{{ $ink }}">{{ $row['text'] }}</text>
						@break
						@case('rule')
						<line x1="40" y1="{{ $row['y'] }}" x2="{{ $paperW - 40 }}" y2="{{ $row['y'] }}" stroke="{{ $ink }}" stroke-width="3" stroke-dasharray="10 8"/>
						@break
						@case('item')
						@php [$fill] = $p['accents'][$row['n'] % count($p['accents'])]; @endphp
						<rect x="40" y="{{ $row['y'] - 20 }}" width="22" height="22" rx="4" fill="{{ $fill }}" stroke="{{ $ink }}" stroke-width="2"/>
						<text x="76" y="{{ $row['y'] }}" class="pt" font-size="28" fill="{{ $ink }}">{{ $row['left'] }}</text>
						<text x="{{ $paperW - 40 }}" y="{{ $row['y'] }}" text-anchor="end" class="pt" font-size="28" fill="{{ $ink }}">{{ $row['right'] }}</text>
						@break
						@case('name')
						<text x="76" y="{{ $row['y'] }}" class="ph" font-size="31" fill="{{ $ink }}">{{ $row['text'] }}</text>
						@break
						@case('small')
						<text x="76" y="{{ $row['y'] }}" class="pt" font-size="22" fill="{{ $ink }}" opacity=".7">{{ $row['text'] }}</text>
						@break
						@case('pair')
						<text x="40" y="{{ $row['y'] }}" class="pt" font-size="24" fill="{{ $ink }}">{{ $row['left'] }}</text>
						<text x="{{ $paperW - 40 }}" y="{{ $row['y'] }}" text-anchor="end" class="pt" font-size="24" fill="{{ $ink }}">{{ $row['right'] }}</text>
						@break
						@case('total')
						<text x="40" y="{{ $row['y'] }}" class="ph" font-size="34" fill="{{ $ink }}">{{ $row['left'] }}</text>
						<text x="{{ $paperW - 40 }}" y="{{ $row['y'] }}" text-anchor="end" class="ph" font-size="34" fill="{{ $ink }}">{{ $row['right'] }}</text>
						@break
						@case('barcode')
						<g transform="translate({{ ($paperW - 600) / 2 }} {{ $row['y'] }})">
							@foreach ($bars as [$x, $w])
							<rect x="{{ $x }}" width="{{ $w }}" height="64" fill="{{ $ink }}"/>
							@endforeach
						</g>
						@break
					@endswitch
				@endforeach
			</g>
		</g>
		<g class="pm-pop" style="animation-delay: 2.4s">
			<g transform="translate(10 130) rotate(-14)">
				<circle r="92" fill="{{ $p['accents'][0][0] }}" stroke="{{ $p['line'] }}" stroke-width="6" filter="url(#poster-shadow)"/>
				<circle r="76" fill="none" stroke="{{ $p['accents'][0][1] }}" stroke-width="3" stroke-dasharray="8 6"/>
				<text y="-4" text-anchor="middle" class="ph" font-size="36" fill="{{ $p['accents'][0][1] }}">GO</text>
				<text y="34" text-anchor="middle" class="ph" font-size="36" fill="{{ $p['accents'][0][1] }}">OUT!</text>
			</g>
		</g>
	</g>

	@include('posters.partials.decorations', ['spots' => [
		[1000, 140, 96, 12], [80, 480, 92, -10], [1000, 760, 92, 8], [80, 1040, 92, 10],
		[1000, 1240, 88, -8], [80, 1260, 80, -6], [1000, 450, 76, -10], [80, 760, 76, 6], [1000, 1010, 76, 12],
	]])
</svg>
