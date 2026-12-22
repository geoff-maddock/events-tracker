<x-list-table :columns="['ID' => 'admin', 'Name', 'Slug' => 'admin', 'Created', 'Actions' => 'actions']" :empty="!isset($blogs) || count($blogs) === 0" empty-text="No blogs listed." :items="$listState ?? ''">
	@foreach ($blogs ?? [] as $blog)
	<tr>
		<x-list-table.cell label="ID" admin>{{ $blog->id }}</x-list-table.cell>
		<x-list-table.cell label="Name" primary><a href="{{ route('blogs.show', $blog->slug) }}" class="text-primary hover:underline">{{ $blog->name }}</a></x-list-table.cell>
		<x-list-table.cell label="Slug" admin>{{ $blog->slug }}</x-list-table.cell>
		<x-list-table.cell label="Created" muted>{{ $blog->created_at->format('M j, Y') }}</x-list-table.cell>
		<x-list-table.cell actions>
			@can('edit_blog')
			<a href="{{ route('blogs.edit', $blog->slug) }}" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Edit" aria-label="Edit"><i class="bi bi-pencil text-primary" aria-hidden="true"></i></a>
			@endcan
		</x-list-table.cell>
	</tr>
	@endforeach
</x-list-table>
