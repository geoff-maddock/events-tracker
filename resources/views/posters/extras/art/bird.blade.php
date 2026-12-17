{{-- A round robin hopping along, side-on, facing right, feet on y = 0. --}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"';
	$line = e($p['line']);
@endphp
<g transform="translate(0 -2.5)">
<path d="M-6 -22 L-10 -3 M-18 -1 L-10 -3 L-3 -1 M8 -22 L6 -3 M-2 -1 L6 -3 L14 -1" fill="none" stroke="#f08c00" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
<path d="M-26 -46 L-46 -64 L-41 -50 L-47 -36 Z" fill="#1864ab" {!! $o !!}/>
<path d="M-32 -44 C-32 -68 0 -78 20 -68 C38 -58 36 -26 8 -20 C-14 -16 -32 -24 -32 -44 Z" fill="#4dabf7" {!! $o !!}/>
<path d="M16 -64 C34 -54 32 -30 10 -22 C20 -36 22 -50 16 -64 Z" fill="#ff6b6b"/>
<path d="M-22 -50 C-10 -62 12 -58 10 -42 C0 -32 -18 -36 -22 -50 Z" fill="#1c7ed6" {!! $o !!}/>
<path d="M-14 -46 C-6 -50 2 -48 4 -42" fill="none" stroke="#a5d8ff" stroke-width="3" stroke-linecap="round"/>
<path d="M14 -82 C14 -92 22 -94 24 -86 C26 -94 34 -92 32 -82" fill="#4dabf7" {!! $o !!}/>
<circle cx="24" cy="-68" r="16" fill="#4dabf7" {!! $o !!}/>
<path d="M38 -72 L48 -66 L38 -61 Z" fill="#ffb703" stroke="{{ $line }}" stroke-width="3" stroke-linejoin="round"/>
<circle cx="29" cy="-72" r="5.5" fill="#ffffff" stroke="{{ $line }}" stroke-width="2.5"/>
<circle cx="30.5" cy="-72" r="2.8" fill="#1b1b1b"/>
<circle cx="22" cy="-61" r="3.5" fill="#ff8fab"/>
</g>
