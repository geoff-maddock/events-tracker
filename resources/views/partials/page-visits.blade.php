{{--
    Page changes with and without a full reload (#2607). In the head, so every
    script after it can use:

      onPage(fn)     run fn(signal) once this page's markup is there. For a page's
                     own inline script, in place of DOMContentLoaded, which only
                     happens on a full load. Pass { signal } to each listener put on
                     document or window: it is removed when the page changes.
      everyPage(fn)  the same, now and again after each page change. For a script
                     that is loaded once and serves every page.
      visitPage(url) go to a page, without a reload where that is possible.
      cameBack()     whether Back or Forward led to this page.

    The page changes themselves are resources/assets/js/page-visits.js, loaded only
    where the page-visits meta tag is. Its content says which paths it covers.
--}}
@use('App\Services\PageVisits')
@if (PageVisits::covers(request()->path()))
	@php(\Illuminate\Support\Facades\Vite::useScriptTagAttributes(['data-turbo-track' => 'reload']))
	<meta name="page-visits" content="{{ PageVisits::pattern() }}">
	{{-- after a deploy that changed one of the scripts at the end of the body, load the next page in full --}}
	<meta name="page-scripts" content="{{ md5(implode(',', array_map('filemtime', glob(public_path('js/*.js')) ?: []))) }}" data-turbo-track="reload">
	{{-- each page is fetched fresh, Back included: a kept copy would have its scripts' changes made twice --}}
	<meta name="turbo-cache-control" content="no-cache">
	{{-- don't fetch pages for links that are only pointed at --}}
	<meta name="turbo-prefetch" content="false">
@elseif (PageVisits::enabled())
	<meta name="turbo-visit-control" content="reload">
@endif
	<script>
		(function () {
			var life = new AbortController();
			var every = [];
			var ready = false;
			document.addEventListener('DOMContentLoaded', function () { ready = true; });
			window.onPage = function (fn) {
				if (ready) {
					fn(life.signal);
				} else {
					document.addEventListener('DOMContentLoaded', function () { fn(life.signal); }, { once: true });
				}
			};
			window.everyPage = function (fn) {
				every.push(fn);
				window.onPage(fn);
			};
			window.visitPage = function (url) { window.location.href = url; };
			// was this page reached with Back or Forward?
			window.cameBack = function () {
				var load = performance.getEntriesByType('navigation')[0];
				return Boolean(load) && load.type === 'back_forward';
			};
			document.addEventListener('turbo:before-render', function () {
				life.abort();
				life = new AbortController();
			});
			document.addEventListener('turbo:render', function () {
				every.forEach(function (fn) { fn(life.signal); });
			});
			// a stylesheet that loads as print, so it doesn't hold up the page, then applies. The tag itself is
			// left as it is: a page change compares it with the next page's, and would add a changed one again
			window.applyDeferredStyles = function (link) {
				var applied = link.cloneNode();
				applied.removeAttribute('media');
				applied.removeAttribute('onload');
				link.onload = null;
				link.after(applied);
			};
		})();
	</script>
