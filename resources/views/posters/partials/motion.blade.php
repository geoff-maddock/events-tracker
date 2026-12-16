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
	.pm-pulse { transform-box: fill-box; transform-origin: left center; animation: pm-pulse .8s ease-in-out infinite alternate; }
	@keyframes pm-pulse { from { transform: scale(1) } to { transform: scale(1.08) } }
	.pm-bob { transform-box: fill-box; transform-origin: center; animation: pm-bob 1.6s ease-in-out infinite alternate; }
	@keyframes pm-bob { from { transform: translateY(0) } to { transform: translateY(-6px) } }
}
</style>
