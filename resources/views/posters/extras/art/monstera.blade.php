{{--
    A big split monstera leaf rising from behind an edge (y = 0), its tip
    showing up to y = −45 and its stalk going on down behind the part.
--}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"';
	$half = 'M0 -42 C16 -42 28 -36 32 -28 L13 -18 C30 -20 42 -12 45 -2 L17 4 C34 6 45 16 43 28 L15 24 C27 32 31 42 24 50 C16 54 6 52 0 48 Z';
@endphp
<path d="M0 48 L0 56" fill="none" stroke="#2d6a4f" stroke-width="8" stroke-linecap="round"/>
<path d="{{ $half }}" fill="#2d6a4f" {!! $o !!}/>
<path d="{{ $half }}" transform="scale(-1 1)" fill="#2d6a4f" {!! $o !!}/>
<path d="M0 -38 L0 46 M0 -22 L22 -30 M0 -6 L30 -8 M0 12 L32 14 M0 30 L22 40 M0 -22 L-22 -30 M0 -6 L-30 -8 M0 12 L-32 14 M0 30 L-22 40" fill="none" stroke="#74c69d" stroke-width="3" stroke-linecap="round"/>
<path d="M-14 -34 C-20 -30 -24 -24 -24 -18" fill="none" stroke="#b7e4c7" stroke-width="3" stroke-linecap="round"/>
