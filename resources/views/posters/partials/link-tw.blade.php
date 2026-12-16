{{-- The header action that opens a list's poster: an icon, like the other header actions. Admins only for now. --}}
@can('admin')
<a href="{{ $href }}"
	class="p-1 rounded-lg hover:bg-accent text-muted-foreground hover:text-foreground transition-colors"
	title="Make a poster" aria-label="Make a poster" data-poster-link>
	<i class="bi bi-image text-xl" aria-hidden="true"></i>
</a>
@endcan
