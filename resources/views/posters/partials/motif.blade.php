{{--
    One small drawing, in a 100×100 box centred on 0,0, outlined in the
    palette's line colour like a sticker. $name is one of PosterDecorations'
    motifs; the fruit, animals and plants keep their own colours, the music
    and sparkles take the palette's accents.
--}}
@php
	$o = 'stroke="' . e($p['line']) . '" stroke-width="4" stroke-linejoin="round" stroke-linecap="round"';
	$a0 = $p['accents'][0][0];
	$a1 = $p['accents'][1][0];
	$a2 = $p['accents'][2][0];
@endphp
@switch($name)
	@case('cherry')
		<path d="M-14 14 C-10 -10 0 -28 6 -36 M16 18 C12 -6 8 -24 6 -36" fill="none" {!! $o !!}/>
		<path d="M6 -36 C18 -44 32 -40 36 -30 C24 -26 14 -28 6 -36 Z" fill="#52b788" {!! $o !!}/>
		<circle cx="-16" cy="22" r="17" fill="#e63946" {!! $o !!}/>
		<circle cx="18" cy="26" r="17" fill="#e63946" {!! $o !!}/>
		<circle cx="-22" cy="16" r="4" fill="#ffffff" opacity=".8"/>
		@break
	@case('lemon')
		<circle r="36" fill="#ffd23f" {!! $o !!}/>
		<circle r="27" fill="#fff3b0"/>
		@foreach ([0, 60, 120, 180, 240, 300] as $deg)
		<path d="M0 0 L0 -25" transform="rotate({{ $deg }})" stroke="#ffd23f" stroke-width="5" stroke-linecap="round"/>
		@endforeach
		<circle r="5" fill="#ffd23f"/>
		@break
	@case('strawberry')
		<path d="M-30 -14 C-30 -30 30 -30 30 -14 C30 10 10 34 0 40 C-10 34 -30 10 -30 -14 Z" fill="#ff4d6d" {!! $o !!}/>
		@foreach ([[-14, -6], [4, -10], [16, 2], [-6, 10], [8, 18], [-16, 12], [0, 28]] as [$sx, $sy])
		<ellipse cx="{{ $sx }}" cy="{{ $sy }}" rx="2.5" ry="4" fill="#ffe066"/>
		@endforeach
		<path d="M0 -26 L-16 -36 L-6 -24 L-20 -22 L0 -18 L20 -22 L6 -24 L16 -36 Z" fill="#52b788" {!! $o !!}/>
		@break
	@case('pear')
		<path d="M0 -26 C12 -26 12 -8 16 2 C30 14 26 40 0 40 C-26 40 -30 14 -16 2 C-12 -8 -12 -26 0 -26 Z" fill="#a7c957" {!! $o !!}/>
		<path d="M0 -26 C0 -32 2 -38 6 -42" fill="none" {!! $o !!}/>
		<path d="M4 -34 C14 -42 26 -38 28 -30 C18 -28 10 -28 4 -34 Z" fill="#52b788" {!! $o !!}/>
		@break
	@case('cat')
		<path d="M-30 -10 L-30 -42 L-12 -26 Z M30 -10 L30 -42 L12 -26 Z" fill="#f4a261" {!! $o !!}/>
		<circle r="32" cy="4" fill="#f4a261" {!! $o !!}/>
		<circle cx="-12" cy="0" r="4.5" fill="{{ $p['line'] }}"/>
		<circle cx="12" cy="0" r="4.5" fill="{{ $p['line'] }}"/>
		<path d="M-5 10 L5 10 L0 16 Z" fill="#ff8fab"/>
		<path d="M-8 22 C-4 26 0 24 0 18 C0 24 4 26 8 22 M-36 8 L-18 12 M-36 18 L-18 16 M36 8 L18 12 M36 18 L18 16" fill="none" stroke="{{ $p['line'] }}" stroke-width="2.5" stroke-linecap="round"/>
		@break
	@case('bird')
		<path d="M-34 10 C-30 -14 10 -22 26 -6 C34 4 28 26 0 28 C-20 28 -32 22 -34 10 Z" fill="#48cae4" {!! $o !!}/>
		<path d="M26 -6 L42 -2 L28 4 Z" fill="#ffb703" {!! $o !!}/>
		<circle cx="16" cy="-6" r="4" fill="{{ $p['line'] }}"/>
		<path d="M-14 4 C-6 -6 8 -2 4 10 C-2 16 -12 14 -14 4 Z" fill="#0096c7" {!! $o !!}/>
		<path d="M-6 28 L-10 40 M4 28 L2 40" fill="none" {!! $o !!}/>
		@break
	@case('fish')
		<path d="M-28 0 C-16 -26 20 -26 32 0 C20 26 -16 26 -28 0 Z" fill="#ff9f1c" {!! $o !!}/>
		<path d="M-28 0 L-44 -16 L-42 0 L-44 16 Z" fill="#ff9f1c" {!! $o !!}/>
		<path d="M-4 -18 C-8 -6 -8 6 -4 18 M8 -18 C4 -6 4 6 8 18" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round"/>
		<circle cx="20" cy="-4" r="4.5" fill="{{ $p['line'] }}"/>
		@break
	@case('snail')
		<path d="M-38 28 L30 28 C40 28 42 18 36 14 L36 -10 M36 -10 L30 -26 M36 -10 L44 -24" fill="none" {!! $o !!}/>
		<path d="M-38 28 C-38 20 -20 22 30 22 L30 28 Z" fill="#ffd6a5" {!! $o !!}/>
		<circle cx="-4" cy="0" r="26" fill="#c77dff" {!! $o !!}/>
		<path d="M-4 0 C-4 -6 6 -6 6 2 C6 12 -10 12 -12 0 C-14 -14 6 -18 14 -6" fill="none" stroke="{{ $p['line'] }}" stroke-width="3.5" stroke-linecap="round"/>
		@break
	@case('leaf')
		<path d="M-34 34 C-38 -10 -4 -38 36 -36 C38 4 8 38 -34 34 Z" fill="#52b788" {!! $o !!}/>
		<path d="M-34 34 L22 -22 M-10 10 L-10 -8 M4 -4 L4 -20 M-10 10 L8 10 M4 -4 L20 -4" fill="none" stroke="{{ $p['line'] }}" stroke-width="3" stroke-linecap="round"/>
		@break
	@case('flower')
		@foreach ([0, 72, 144, 216, 288] as $deg)
		<ellipse cx="0" cy="-22" rx="14" ry="20" transform="rotate({{ $deg }})" fill="#ff70a6" {!! $o !!}/>
		@endforeach
		<circle r="13" fill="#ffd60a" {!! $o !!}/>
		@break
	@case('cactus')
		<path d="M-22 22 L22 22 L16 44 L-16 44 Z" fill="#e76f51" {!! $o !!}/>
		<path d="M-12 22 L-12 -30 C-12 -46 12 -46 12 -30 L12 22 Z" fill="#2d6a4f" {!! $o !!}/>
		<path d="M-12 4 L-24 4 C-32 4 -32 -4 -32 -12 L-32 -20 C-32 -26 -24 -26 -24 -20 L-24 -6 L-12 -6 M12 -4 L26 -4 C32 -4 32 -12 32 -18 L32 -26 C32 -32 24 -32 24 -26 L24 -14 L12 -14" fill="#2d6a4f" {!! $o !!}/>
		<path d="M0 -34 L0 14" stroke="#95d5b2" stroke-width="3" stroke-dasharray="4 6"/>
		@break
	@case('mushroom')
		<path d="M-12 4 L-14 38 L14 38 L12 4 Z" fill="#f1faee" {!! $o !!}/>
		<path d="M-40 8 C-40 -30 40 -30 40 8 Z" fill="#e63946" {!! $o !!}/>
		<circle cx="-18" cy="-8" r="6" fill="#ffffff"/>
		<circle cx="8" cy="-16" r="5" fill="#ffffff"/>
		<circle cx="24" cy="-2" r="4.5" fill="#ffffff"/>
		@break
	@case('star')
		<path d="M0 -40 L11 -13 L40 -12 L17 6 L25 36 L0 19 L-25 36 L-17 6 L-40 -12 L-11 -13 Z" fill="{{ $a0 }}" {!! $o !!}/>
		@break
	@case('sparkle')
		<path d="M0 -42 C4 -12 12 -4 42 0 C12 4 4 12 0 42 C-4 12 -12 4 -42 0 C-12 -4 -4 -12 0 -42 Z" fill="{{ $a1 }}" {!! $o !!}/>
		<path d="M30 -34 C31 -28 33 -26 39 -25 C33 -24 31 -22 30 -16 C29 -22 27 -24 21 -25 C27 -26 29 -28 30 -34 Z" fill="{{ $a2 }}" {!! $o !!}/>
		@break
	@case('heart')
		<path d="M0 36 C-20 22 -40 6 -40 -12 C-40 -30 -16 -36 0 -18 C16 -36 40 -30 40 -12 C40 6 20 22 0 36 Z" fill="{{ $a0 }}" {!! $o !!}/>
		<path d="M-24 -14 C-24 -20 -18 -24 -12 -22" fill="none" stroke="#ffffff" stroke-width="4" stroke-linecap="round" opacity=".7"/>
		@break
	@case('moon')
		<path d="M10 -38 C-18 -36 -36 -12 -32 12 C-28 34 -2 44 20 34 C-2 30 -14 12 -12 -6 C-10 -22 0 -34 10 -38 Z" fill="#ffe066" {!! $o !!}/>
		@break
	@case('note')
		<path d="M-4 22 L-4 -34 C8 -30 20 -24 26 -10" fill="none" {!! $o !!}/>
		<ellipse cx="-16" cy="24" rx="15" ry="11" transform="rotate(-20 -16 24)" fill="{{ $a0 }}" {!! $o !!}/>
		@break
	@case('vinyl')
		<circle r="38" fill="#141414" {!! $o !!}/>
		<circle r="28" fill="none" stroke="#3a3a3a" stroke-width="2"/>
		<circle r="20" fill="none" stroke="#3a3a3a" stroke-width="2"/>
		<circle r="12" fill="{{ $a1 }}"/>
		<circle r="3" fill="#141414"/>
		@break
	@case('cassette')
		<rect x="-40" y="-26" width="80" height="52" rx="6" fill="{{ $a2 }}" {!! $o !!}/>
		<rect x="-28" y="-16" width="56" height="20" rx="4" fill="#ffffff" {!! $o !!}/>
		<circle cx="-14" cy="-6" r="5" fill="{{ $p['line'] }}"/>
		<circle cx="14" cy="-6" r="5" fill="{{ $p['line'] }}"/>
		<path d="M-22 26 L-16 12 L16 12 L22 26" fill="none" {!! $o !!}/>
		@break
	@case('waves')
		<path d="M-40 -18 C-26 -32 -14 -4 0 -18 C14 -32 26 -4 40 -18 M-40 2 C-26 -12 -14 16 0 2 C14 -12 26 16 40 2 M-40 22 C-26 8 -14 36 0 22 C14 8 26 36 40 22" fill="none" stroke="{{ $a0 }}" stroke-width="7" stroke-linecap="round"/>
		@break
@endswitch
