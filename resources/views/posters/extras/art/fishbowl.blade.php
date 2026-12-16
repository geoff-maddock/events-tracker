{{-- A goldfish bowl out for a walk on two little legs, facing right, feet on y = 0. --}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"';
	$line = e($p['line']);
@endphp
<g transform="translate(0 -2.5)">
<path d="M-12 -18 L-14 -6 M12 -18 L16 -6" fill="none" stroke="{{ $line }}" stroke-width="5" stroke-linecap="round"/>
<path d="M-26 0 C-26 -8 -10 -10 -8 -4 L-8 0 Z M8 0 L8 -4 C10 -10 28 -8 28 0 Z" fill="#ff4d6d" {!! $o !!}/>
<path d="M-22 -86 C-44 -78 -46 -24 -18 -15 L18 -15 C46 -24 44 -78 22 -86 Z" fill="#a5d8ff" {!! $o !!}/>
<path d="M-38 -62 C-26 -56 -14 -68 0 -62 C14 -56 26 -68 38 -62 C42 -40 34 -20 18 -17 L-18 -17 C-34 -20 -42 -40 -38 -62 Z" fill="#4dabf7"/>
<path d="M-38 -62 C-26 -56 -14 -68 0 -62 C14 -56 26 -68 38 -62" fill="none" stroke="#e7f5ff" stroke-width="3" stroke-linecap="round"/>
<path d="M-14 -40 C-8 -54 18 -54 22 -40 C18 -26 -8 -26 -14 -40 Z" fill="#ff922b" {!! $o !!}/>
<path d="M-14 -40 L-26 -50 L-24 -40 L-26 -30 Z" fill="#ff922b" {!! $o !!}/>
<circle cx="12" cy="-43" r="3" fill="#1b1b1b"/>
<circle cx="30" cy="-58" r="3" fill="none" stroke="#ffffff" stroke-width="2"/>
<circle cx="34" cy="-70" r="4.5" fill="none" stroke="#ffffff" stroke-width="2"/>
<path d="M-30 -70 C-34 -58 -34 -44 -28 -32" fill="none" stroke="#ffffff" stroke-width="4" stroke-linecap="round"/>
<ellipse cx="0" cy="-86" rx="24" ry="5" fill="#d0ebff" {!! $o !!}/>
</g>
