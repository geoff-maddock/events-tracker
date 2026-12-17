{{-- The header action that opens a list's poster: an icon, like the other header actions. Admins only for now.
     Takes a `route` name and its `params`, not a pre-built `href`: the route() call must happen inside this
     @can so it is never evaluated for non-admins. These links sit on public pages (home, event, series, entity,
     tag), so a route() run on every visit turned a stale route cache after deploy into site-wide fatals
     (EVENTREPO-107 / -106 / -109). --}}
@can('admin')
<a href="{{ route($route, $params ?? []) }}"
	class="p-1 rounded-lg hover:bg-accent text-muted-foreground hover:text-foreground transition-colors"
	title="Make a poster" aria-label="Make a poster" data-poster-link>
	<i class="bi bi-image text-xl" aria-hidden="true"></i>
</a>
@endcan
