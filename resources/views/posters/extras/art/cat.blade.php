{{-- A ginger cat, side-on and mid-stride, facing right, feet on y = 0. --}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"';
	$line = e($p['line']);
@endphp
<g fill="none" stroke-linecap="round" stroke-linejoin="round">
	<path d="M-28 -42 C-38 -46 -42 -62 -36 -74 C-34 -79 -28 -79 -29 -73" stroke="{{ $line }}" stroke-width="15"/>
	<path d="M-28 -42 C-38 -46 -42 -62 -36 -74 C-34 -79 -28 -79 -29 -73" stroke="#ff922b" stroke-width="9"/>
	<path d="M-18 -30 L-12 -7 M22 -30 L28 -7" stroke="{{ $line }}" stroke-width="15"/>
	<path d="M-18 -30 L-12 -7 M22 -30 L28 -7" stroke="#e8590c" stroke-width="9"/>
</g>
<ellipse cx="-2" cy="-40" rx="31" ry="17" fill="#ff922b" {!! $o !!}/>
<path d="M-14 -27 C-4 -22 10 -22 20 -27" fill="none" stroke="#fff4e6" stroke-width="6" stroke-linecap="round"/>
<path d="M-16 -55 C-12 -48 -12 -42 -16 -36 M-4 -57 C0 -50 0 -43 -4 -37 M8 -56 C12 -50 12 -44 8 -38" fill="none" stroke="#d9480f" stroke-width="5" stroke-linecap="round"/>
<g fill="none" stroke-linecap="round" stroke-linejoin="round">
	<path d="M-26 -32 L-34 -7 M12 -32 L8 -7" stroke="{{ $line }}" stroke-width="15"/>
	<path d="M-26 -32 L-34 -7 M12 -32 L8 -7" stroke="#ff922b" stroke-width="9"/>
	<path d="M-38 -5 L-30 -5 M4 -5 L12 -5" stroke="#fff4e6" stroke-width="5"/>
</g>
<path d="M14 -64 L16 -86 L30 -72 Z M30 -73 L44 -84 L44 -62 Z" fill="#ff922b" {!! $o !!}/>
<path d="M18 -70 L19 -79 L25 -73 Z M35 -74 L40 -78 L40 -69 Z" fill="#ffa8a8"/>
<circle cx="28" cy="-56" r="17" fill="#ff922b" {!! $o !!}/>
<path d="M22 -71 L23 -64 M28 -73 L28 -66" fill="none" stroke="#d9480f" stroke-width="4" stroke-linecap="round"/>
<ellipse cx="38" cy="-49" rx="9" ry="7" fill="#fff4e6" stroke="{{ $line }}" stroke-width="3"/>
<path d="M42 -55 L47 -55 L44.5 -51 Z" fill="#ff6b81"/>
<ellipse cx="31" cy="-60" rx="3.5" ry="5.5" fill="#1b1b1b"/>
<circle cx="32" cy="-62" r="1.4" fill="#ffffff"/>
<path d="M36 -46 L49 -43 M36 -48 L49 -50" fill="none" stroke="{{ $line }}" stroke-width="2" stroke-linecap="round"/>
