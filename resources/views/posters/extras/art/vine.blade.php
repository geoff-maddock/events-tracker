{{--
    A leafy vine draped over a corner at (0, 0): along the top, then down to
    the right, with a shorter strand and two flowers; within x 0–70, y −15–85.
--}}
@php
	$line = e($p['line']);
	// A leaf from its stalk at (lx, ly), $len long, pointing down turned by $deg.
	$leaf = function (float $lx, float $ly, float $deg, float $len, string $fill) use ($line): string {
		$w = 0.5 * $len;
		return '<g transform="translate(' . $lx . ' ' . $ly . ') rotate(' . $deg . ')">'
			. '<path d="M0 0 C' . (-$w) . ' ' . (0.3 * $len) . ' ' . (-0.7 * $w) . ' ' . (0.85 * $len) . ' 0 ' . $len . ' C' . (0.7 * $w) . ' ' . (0.85 * $len) . ' ' . $w . ' ' . (0.3 * $len) . ' 0 0 Z" fill="' . $fill . '" stroke="' . $line . '" stroke-width="4" stroke-linejoin="round"/>'
			. '<path d="M0 3 L0 ' . (0.75 * $len) . '" stroke="#b7e4c7" stroke-width="2" stroke-linecap="round"/></g>';
	};
	$dark = '#2d6a4f';
	$mid = '#40916c';
	$light = '#74c69d';
@endphp
<g fill="none" stroke-linecap="round" stroke-linejoin="round">
	<path d="M-1 -3 C14 -12 34 -12 42 0 C50 12 38 28 42 42 C46 56 36 64 38 74 M20 -9 C16 6 24 18 18 34" stroke="{{ $line }}" stroke-width="9"/>
	<path d="M-1 -3 C14 -12 34 -12 42 0 C50 12 38 28 42 42 C46 56 36 64 38 74 M20 -9 C16 6 24 18 18 34" stroke="#52b788" stroke-width="4"/>
</g>
{!! $leaf(18, 22, 40, 16, $mid) !!}
{!! $leaf(18, 33, -25, 17, $light) !!}
{!! $leaf(8, -6, 30, 20, $dark) !!}
{!! $leaf(30, -10, -20, 20, $light) !!}
{!! $leaf(41, -2, -70, 22, $dark) !!}
{!! $leaf(41, 12, 60, 20, $light) !!}
{!! $leaf(42, 28, -62, 22, $mid) !!}
{!! $leaf(40, 42, 50, 20, $dark) !!}
{!! $leaf(42, 54, -40, 20, $light) !!}
{!! $leaf(38, 64, 35, 17, $mid) !!}
{!! $leaf(38, 72, -10, 13, $dark) !!}
@foreach ([[34, 6], [46, 48]] as [$fx, $fy])
<g transform="translate({{ $fx }} {{ $fy }})">
	@foreach ([0, 72, 144, 216, 288] as $deg)
	<ellipse cy="-5" rx="3.6" ry="5.4" transform="rotate({{ $deg }})" fill="#ff70a6" stroke="{{ $line }}" stroke-width="2"/>
	@endforeach
	<circle r="2.6" fill="#ffd60a"/>
</g>
@endforeach
