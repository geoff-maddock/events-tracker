{{-- Two beamed quavers, bold, in a 100 box centred on 0,0: the music trail's note. --}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="4.5" stroke-linejoin="round" stroke-linecap="round"';
@endphp
<path d="M-26 -30 L-18 -31 L-18 24 L-26 24 Z M24 -40 L32 -41 L32 14 L24 14 Z" fill="{{ $p['accents'][1][0] }}" {!! $o !!}/>
<path d="M-26 -34 L32 -44 L32 -28 L-26 -18 Z" fill="{{ $p['accents'][1][0] }}" {!! $o !!}/>
<ellipse cx="-30" cy="24" rx="14" ry="10" transform="rotate(-20 -30 24)" fill="{{ $p['accents'][1][0] }}" {!! $o !!}/>
<ellipse cx="20" cy="14" rx="14" ry="10" transform="rotate(-20 20 14)" fill="{{ $p['accents'][1][0] }}" {!! $o !!}/>
<ellipse cx="-34" cy="21" rx="4" ry="2.5" transform="rotate(-20 -34 21)" fill="#ffffff" opacity=".7"/>
<ellipse cx="16" cy="11" rx="4" ry="2.5" transform="rotate(-20 16 11)" fill="#ffffff" opacity=".7"/>
