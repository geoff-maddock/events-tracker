{{--
    How a poster moves on the page. Saving the image removes this style
    (data-poster-motion), so the picture is the poster at rest. Each moving
    part is a <g class="pm-…" style="animation-delay: …">; a 12 second loop:
    in by about 4s, held, out in a wave from about 10.5s.
--}}
<style data-poster-motion>
@media (prefers-reduced-motion: no-preference) {
	.pm-slam, .pm-drop, .pm-pop, .pm-slide, .pm-slide-left, .pm-rise, .pm-print {
		transform-box: fill-box; transform-origin: center;
		animation-duration: 12s; animation-iteration-count: infinite; animation-fill-mode: both;
		animation-timing-function: cubic-bezier(.2, .9, .3, 1.2);
	}
	.pm-slam { animation-name: pm-slam; }
	.pm-drop { animation-name: pm-drop; }
	.pm-pop { animation-name: pm-pop; }
	.pm-slide { animation-name: pm-slide; }
	.pm-slide-left { animation-name: pm-slide-left; }
	.pm-rise { animation-name: pm-rise; }
	.pm-print { animation-name: pm-print; animation-timing-function: steps(18, end); }
	@keyframes pm-slam { 0% { transform: scale(2.2) rotate(-6deg); opacity: 0 } 5% { transform: scale(.96); opacity: 1 } 7%, 88% { transform: none; opacity: 1 } 95%, 100% { transform: translateY(-60px); opacity: 0 } }
	@keyframes pm-drop { 0% { transform: translateY(-260px) rotate(-14deg); opacity: 0 } 5% { transform: translateY(12px) rotate(3deg); opacity: 1 } 7%, 88% { transform: none; opacity: 1 } 95%, 100% { transform: translateY(80px) rotate(8deg); opacity: 0 } }
	@keyframes pm-pop { 0% { transform: scale(0) rotate(-20deg) } 5% { transform: scale(1.18) rotate(4deg) } 7%, 88% { transform: none } 95%, 100% { transform: scale(0) } }
	@keyframes pm-slide { 0% { transform: translateX(160px); opacity: 0 } 5% { transform: translateX(-8px); opacity: 1 } 7%, 88% { transform: none; opacity: 1 } 95%, 100% { transform: translateX(-80px); opacity: 0 } }
	@keyframes pm-slide-left { 0% { transform: translateX(-160px); opacity: 0 } 5% { transform: translateX(8px); opacity: 1 } 7%, 88% { transform: none; opacity: 1 } 95%, 100% { transform: translateX(80px); opacity: 0 } }
	@keyframes pm-rise { 0% { transform: translateY(220px); opacity: 0 } 5% { transform: translateY(-10px); opacity: 1 } 7%, 88% { transform: none; opacity: 1 } 95%, 100% { transform: translateY(160px); opacity: 0 } }
	@keyframes pm-print { 0% { transform: translateY(1300px) } 14%, 88% { transform: none; opacity: 1 } 95%, 100% { transform: translateY(-1400px); opacity: 1 } }
	.pm-spin { transform-box: fill-box; transform-origin: center; animation: pm-spin 3s ease-in-out infinite alternate; }
	@keyframes pm-spin { from { transform: rotate(-10deg) } to { transform: rotate(10deg) scale(1.06) } }
	.pm-reel { transform-box: fill-box; transform-origin: center; animation: pm-reel 4s linear infinite; }
	@keyframes pm-reel { from { transform: rotate(0deg) } to { transform: rotate(360deg) } }
	.pm-pulse { transform-box: fill-box; transform-origin: left center; animation: pm-pulse .8s ease-in-out infinite alternate; }
	@keyframes pm-pulse { from { transform: scale(1) } to { transform: scale(1.08) } }
	.pm-blink { animation: pm-blink 1s steps(1, end) infinite; }
	@keyframes pm-blink { 0% { opacity: 1 } 50% { opacity: .3 } }
	.pm-draw { animation: pm-draw 12s ease-in-out infinite both; }
	@keyframes pm-draw { 0% { stroke-dashoffset: 1 } 12%, 88% { stroke-dashoffset: 0 } 96%, 100% { stroke-dashoffset: -1 } }
	.pm-ride { transform-box: fill-box; animation: pm-ride 12s linear infinite both; }
	@keyframes pm-ride { 0%, 16% { transform: translateY(0); opacity: 0 } 19% { opacity: 1 } 80% { transform: translateY(var(--ride)); opacity: 1 } 84%, 100% { transform: translateY(var(--ride)); opacity: 0 } }
	.pm-bob { transform-box: fill-box; transform-origin: center; animation: pm-bob 1.6s ease-in-out infinite alternate; }
	@keyframes pm-bob { from { transform: translateY(0) } to { transform: translateY(-6px) } }
	.pm-walk { animation: pm-walk 12s ease-in-out infinite both; }
	@keyframes pm-walk { 0%, 6% { transform: translateX(0) } 36%, 56% { transform: translateX(var(--walk)) } 84%, 100% { transform: translateX(0) } }
	.pm-step { transform-box: fill-box; transform-origin: bottom center; animation: pm-step 12s ease-in-out infinite both; }
	/* steps only while pm-walk moves (6–36%, 56–84%), still while it sits */
	@keyframes pm-step { 0%, 6%, 10.29%, 14.57%, 18.86%, 23.14%, 27.43%, 31.71%, 36%, 56%, 60%, 64%, 68%, 72%, 76%, 80%, 84%, 100% { transform: none } 8.14%, 12.43%, 16.71%, 21%, 25.29%, 29.57%, 33.86%, 58%, 62%, 66%, 70%, 74%, 78%, 82% { transform: translateY(-5px) rotate(2deg) } }
	.pm-sway { transform-box: fill-box; transform-origin: top center; animation: pm-sway 3s ease-in-out infinite alternate; }
	.pm-sway-root { transform-origin: left top; }
	@keyframes pm-sway { from { transform: rotate(-4deg) } to { transform: rotate(4deg) } }
	.pm-grow { transform-box: fill-box; transform-origin: bottom center; animation: pm-grow 12s cubic-bezier(.2, .9, .3, 1.2) infinite both; }
	@keyframes pm-grow { 0% { transform: scaleY(0) } 7% { transform: scaleY(1.06) } 9%, 100% { transform: none } }
	.pm-twinkle { transform-box: fill-box; transform-origin: center; animation: pm-twinkle 1.2s ease-in-out infinite; }
	@keyframes pm-twinkle { 0%, 100% { transform: none; opacity: 1 } 50% { transform: scale(.72) rotate(12deg); opacity: .55 } }
	.pm-drift { transform-box: fill-box; animation: pm-drift 3s ease-in-out infinite; }
	@keyframes pm-drift { 0%, 15% { transform: none; opacity: 1 } 70% { transform: translateY(-30px); opacity: 0 } 71% { transform: translateY(14px); opacity: 0 } 100% { transform: none; opacity: 1 } }
	.pm-peek { transform-box: fill-box; animation: pm-peek 12s cubic-bezier(.2, .9, .3, 1.2) infinite both; }
	@keyframes pm-peek { 0%, 3% { transform: translateY(40%) } 10%, 100% { transform: none } }
}
</style>
