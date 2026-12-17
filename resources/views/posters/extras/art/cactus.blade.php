{{-- A saguaro in a terracotta pot, with a flower on top, standing on y = 0. --}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"';
	$line = e($p['line']);
@endphp
<path d="M-13 -58 L-24 -58 C-32 -58 -34 -64 -34 -70 L-34 -80 C-34 -88 -24 -88 -24 -80 L-24 -68 L-13 -68 Z" fill="#40916c" {!! $o !!}/>
<path d="M13 -48 L26 -48 C32 -48 34 -54 34 -60 L34 -70 C34 -78 24 -78 24 -70 L24 -58 L13 -58 Z" fill="#40916c" {!! $o !!}/>
<path d="M-14 -34 L-14 -82 C-14 -98 14 -98 14 -82 L14 -34 Z" fill="#2d6a4f" {!! $o !!}/>
<path d="M-5 -88 L-5 -38 M5 -88 L5 -38" fill="none" stroke="#74c69d" stroke-width="3" stroke-linecap="round"/>
<path d="M-12 -76 L-18 -78 M12 -70 L18 -72 M-12 -52 L-18 -54 M12 -44 L18 -46 M-29 -82 L-33 -88 M29 -72 L33 -78" fill="none" stroke="#fff3bf" stroke-width="2.5" stroke-linecap="round"/>
<g transform="translate(2 -88)">
	@foreach ([0, 72, 144, 216, 288] as $deg)
	<ellipse cy="-5" rx="4" ry="6" transform="rotate({{ $deg }})" fill="#ff70a6" stroke="{{ $line }}" stroke-width="2.5"/>
	@endforeach
	<circle r="3" fill="#ffd60a"/>
</g>
<path d="M-26 -30 L26 -30 L20 -2 L-20 -2 Z" fill="#e76f51" {!! $o !!}/>
<rect x="-31" y="-38" width="62" height="12" rx="3" fill="#f4a261" {!! $o !!}/>
<path d="M-16 -16 L16 -16" fill="none" stroke="#f4a261" stroke-width="4" stroke-linecap="round"/>
