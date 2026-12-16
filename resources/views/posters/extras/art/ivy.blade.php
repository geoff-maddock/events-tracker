{{--
    Ivy draped over a corner at (0, 0): a run along the top and three strands
    of pointed leaves hanging down to the right; within x 0–70, y −15–85.
--}}
@php
	$line = e($p['line']);
	// A five-pointed ivy leaf from its stalk at (lx, ly), $len long, pointing down turned by $deg.
	$leaf = function (float $lx, float $ly, float $deg, float $len, string $fill) use ($line): string {
		$pt = fn (float $a, float $b) => round($a * $len, 2) . ' ' . round($b * $len, 2);
		return '<g transform="translate(' . $lx . ' ' . $ly . ') rotate(' . $deg . ')">'
			. '<path d="M0 0 L' . $pt(-0.5, 0.12) . ' L' . $pt(-0.3, 0.42) . ' L' . $pt(-0.48, 0.62) . ' L' . $pt(-0.16, 0.66) . ' L0 ' . $len . ' L' . $pt(0.16, 0.66) . ' L' . $pt(0.48, 0.62) . ' L' . $pt(0.3, 0.42) . ' L' . $pt(0.5, 0.12) . ' Z" fill="' . $fill . '" stroke="' . $line . '" stroke-width="3" stroke-linejoin="round"/>'
			. '<path d="M0 2 L0 ' . (0.8 * $len) . ' M0 ' . (0.35 * $len) . ' L' . $pt(-0.3, 0.55) . ' M0 ' . (0.35 * $len) . ' L' . $pt(0.3, 0.55) . '" fill="none" stroke="#95d5b2" stroke-width="1.4" stroke-linecap="round"/></g>';
	};
	$dark = '#1b4332';
	$mid = '#2d6a4f';
	$light = '#52b788';
	$strand = 'M5 -6 C22 -11 44 -11 64 -5 M14 -8 C8 18 18 44 12 74 M36 -10 C42 10 30 32 36 54 M58 -6 C64 18 52 44 58 66';
@endphp
<g fill="none" stroke-linecap="round" stroke-linejoin="round">
	<path d="{{ $strand }}" stroke="{{ $line }}" stroke-width="7"/>
	<path d="{{ $strand }}" stroke="#40916c" stroke-width="3"/>
</g>
@foreach ([
	[13, -7, -10, 18, $mid], [30, -11, -15, 18, $light], [52, -9, 20, 18, $dark],
	[13, 16, -50, 22, $dark], [16, 36, 20, 20, $light], [12, 56, -35, 20, $mid], [12, 70, 5, 13, $dark],
	[37, 8, -45, 20, $light], [32, 28, 40, 22, $dark], [36, 50, -10, 18, $mid],
	[58, 22, 40, 20, $mid], [56, 42, -15, 18, $light], [58, 62, 15, 17, $dark],
] as [$lx, $ly, $deg, $len, $fill])
{!! $leaf($lx, $ly, $deg, $len, $fill) !!}
@endforeach
