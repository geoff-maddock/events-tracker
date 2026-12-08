<x-list-table :columns="['ID' => 'admin', 'Name', 'Slug', 'Short', 'Actions' => 'actions']" :empty="!isset($entityTypes) || count($entityTypes) === 0" empty-text="No entity types listed.">
	@foreach ($entityTypes ?? [] as $entityType)
	<tr>
		<x-list-table.cell label="ID" admin>{{ $entityType->id }}</x-list-table.cell>
		<x-list-table.cell label="Name" primary><a href="{{ route('entity-types.show', $entityType->id) }}" class="text-primary hover:underline">{{ $entityType->name }}</a></x-list-table.cell>
		<x-list-table.cell label="Slug">{{ $entityType->slug }}</x-list-table.cell>
		<x-list-table.cell label="Short">{{ $entityType->short }}</x-list-table.cell>
		<x-list-table.cell actions>
			@can('edit_entityType')
			<a href="{{ route('entity-types.edit', $entityType->id) }}" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Edit" aria-label="Edit"><i class="bi bi-pencil text-primary" aria-hidden="true"></i></a>
			<form action="{{ route('entity-types.destroy', $entityType->id) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete this entity type?">
				@csrf
				@method('DELETE')
				<button type="submit" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Delete" aria-label="Delete"><i class="bi bi-trash text-destructive" aria-hidden="true"></i></button>
			</form>
			@endcan
		</x-list-table.cell>
	</tr>
	@endforeach
</x-list-table>
