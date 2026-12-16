{{-- A cat's head peeping up over an edge (y = 0), ears and wide eyes showing. --}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"';
	$line = e($p['line']);
@endphp
<path d="M-32 -8 L-28 -42 L-6 -26 Z M32 -8 L28 -42 L6 -26 Z" fill="#ff922b" {!! $o !!}/>
<path d="M-25 -17 L-24 -33 L-13 -25 Z M25 -17 L24 -33 L13 -25 Z" fill="#ffa8a8"/>
<circle cx="0" cy="6" r="34" fill="#ff922b" {!! $o !!}/>
<path d="M-6 -26 L-4 -20 M0 -27 L0 -21 M6 -26 L4 -20" fill="none" stroke="#d9480f" stroke-width="4" stroke-linecap="round"/>
<circle cx="-13" cy="-10" r="9.5" fill="#ffffff" stroke="{{ $line }}" stroke-width="3"/>
<circle cx="13" cy="-10" r="9.5" fill="#ffffff" stroke="{{ $line }}" stroke-width="3"/>
<circle cx="-10" cy="-10" r="5.5" fill="#1b1b1b"/>
<circle cx="16" cy="-10" r="5.5" fill="#1b1b1b"/>
<circle cx="-8" cy="-12" r="1.8" fill="#ffffff"/>
<circle cx="18" cy="-12" r="1.8" fill="#ffffff"/>
<path d="M-5 4 L5 4 L0 10 Z" fill="#ff6b81"/>
