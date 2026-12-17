{{-- A snail on the move with a big striped shell, side-on, facing right, on y = 0. --}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"';
	$line = e($p['line']);
@endphp
<g transform="translate(0 -2.5)">
<path d="M32 -46 L26 -70 M40 -46 L42 -68" fill="none" stroke="{{ $line }}" stroke-width="4" stroke-linecap="round"/>
<circle cx="26" cy="-72" r="5.5" fill="#ffffff" stroke="{{ $line }}" stroke-width="3"/>
<circle cx="42" cy="-70" r="5.5" fill="#ffffff" stroke="{{ $line }}" stroke-width="3"/>
<circle cx="27.5" cy="-72" r="2.6" fill="#1b1b1b"/>
<circle cx="43.5" cy="-70" r="2.6" fill="#1b1b1b"/>
<path d="M-47 -2 C-47 -10 -32 -12 -10 -12 L22 -12 L24 -42 C24 -56 46 -56 46 -42 L46 -9 C46 -3 42 0 36 0 L-44 0 C-46 0 -47 -1 -47 -2 Z" fill="#ffc078" {!! $o !!}/>
<path d="M36 -32 C38 -29 42 -29 44 -32" fill="none" stroke="{{ $line }}" stroke-width="3" stroke-linecap="round"/>
<circle cx="-8" cy="-42" r="30" fill="#da77f2" {!! $o !!}/>
<path d="M-8 -42 C-8 -48 2 -48 2 -40 C2 -30 -16 -30 -18 -42 C-20 -58 6 -62 14 -48 C22 -32 8 -16 -10 -16" fill="none" stroke="#862e9c" stroke-width="7" stroke-linecap="round"/>
<path d="M-8 -42 C-8 -48 2 -48 2 -40 C2 -30 -16 -30 -18 -42 C-20 -58 6 -62 14 -48 C22 -32 8 -16 -10 -16" fill="none" stroke="#ffd43b" stroke-width="2.5" stroke-linecap="round"/>
</g>
