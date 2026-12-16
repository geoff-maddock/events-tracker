{{-- A big spotted toadstool and a small one in a tuft of grass, standing on y = 0. --}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"';
	$line = e($p['line']);
@endphp
<path d="M-12 -50 C-14 -30 -16 -12 -18 -2 L18 -2 C16 -12 14 -30 12 -50 Z" fill="#fff1e6" {!! $o !!}/>
<path d="M-6 -40 C-7 -28 -8 -16 -9 -8" fill="none" stroke="#ffd8a8" stroke-width="4" stroke-linecap="round"/>
<path d="M-40 -48 C-42 -104 42 -104 40 -48 C20 -42 -20 -42 -40 -48 Z" fill="#e03131" {!! $o !!}/>
<ellipse cx="-20" cy="-66" rx="7" ry="6" fill="#ffffff"/>
<ellipse cx="2" cy="-80" rx="8" ry="6" fill="#ffffff"/>
<ellipse cx="22" cy="-64" rx="6" ry="5" fill="#ffffff"/>
<circle cx="-4" cy="-58" r="3.5" fill="#ffffff"/>
<path d="M-38 -8 C-34 -6 -30 -6 -28 -8 L-28 -22 L-38 -22 Z" fill="#fff1e6" {!! $o !!}/>
<path d="M-40 -22 C-42 -38 -22 -38 -24 -22 C-30 -20 -36 -20 -40 -22 Z" fill="#ff922b" {!! $o !!}/>
<circle cx="-34" cy="-29" r="2.5" fill="#ffffff"/>
<path d="M-40 -2 L-36 -14 L-32 -2 M22 -2 L26 -16 L30 -2 M30 -2 L36 -12 L38 -2" fill="#52b788" stroke="{{ $line }}" stroke-width="3" stroke-linejoin="round"/>
<path d="M-42 -1 L40 -1" fill="none" {!! $o !!}/>
