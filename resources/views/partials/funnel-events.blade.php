{{-- What the visitor did just before this page, for Google Analytics (#2579, App\Services\FunnelEvents).
     In the body, so it also runs when a page change only swaps that. A page the browser shows again
     from its own copy on Back has sent its events already. --}}
@if ($funnelEvents = app(\App\Services\FunnelEvents::class)->pull(request()))
	<script>
		if (!window.cameBack()) window.sendFunnelEvents(@json($funnelEvents));
	</script>
@endif
