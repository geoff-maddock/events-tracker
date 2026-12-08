<x-list-table :columns="['ID' => 'admin', 'Name', 'Forum', 'Created', 'Actions' => 'actions']" :empty="!isset($categories) || count($categories) === 0" empty-text="No categories listed.">
	@foreach ($categories ?? [] as $category)
	<tr>
		<x-list-table.cell label="ID" admin>{{ $category->id }}</x-list-table.cell>
		<x-list-table.cell label="Name" primary><a href="{{ route('categories.show', $category->id) }}" class="text-primary hover:underline">{{ $category->name }}</a></x-list-table.cell>
		<x-list-table.cell label="Forum">{{ $category->forum?->name }}</x-list-table.cell>
		<x-list-table.cell label="Created" muted>{{ $category->created_at->format('M j, Y') }}</x-list-table.cell>
		<x-list-table.cell actions>
			@can('edit_category')
			<a href="{{ route('categories.edit', $category->id) }}" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Edit" aria-label="Edit"><i class="bi bi-pencil text-primary" aria-hidden="true"></i></a>
			<form action="{{ route('categories.destroy', $category->id) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete this category?">
				@csrf
				@method('DELETE')
				<button type="submit" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Delete" aria-label="Delete"><i class="bi bi-trash text-destructive" aria-hidden="true"></i></button>
			</form>
			@endcan
		</x-list-table.cell>
	</tr>
	@endforeach
</x-list-table>
