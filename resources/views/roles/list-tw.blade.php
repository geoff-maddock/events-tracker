<x-list-table :columns="['ID' => 'admin', 'Name', 'Slug', 'Short', 'Actions' => 'actions']" :empty="!isset($roles) || count($roles) === 0" empty-text="No roles listed.">
	@foreach ($roles ?? [] as $role)
	<tr>
		<x-list-table.cell label="ID" admin>{{ $role->id }}</x-list-table.cell>
		<x-list-table.cell label="Name" primary>{{ $role->name }}</x-list-table.cell>
		<x-list-table.cell label="Slug">{{ $role->slug }}</x-list-table.cell>
		<x-list-table.cell label="Short">{{ $role->short }}</x-list-table.cell>
		<x-list-table.cell actions>
			<a href="{{ route('roles.edit', $role->id) }}" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Edit" aria-label="Edit"><i class="bi bi-pencil text-primary" aria-hidden="true"></i></a>
			<form action="{{ route('roles.destroy', $role->id) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete this role?">
				@csrf
				@method('DELETE')
				<button type="submit" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Delete" aria-label="Delete"><i class="bi bi-trash text-destructive" aria-hidden="true"></i></button>
			</form>
		</x-list-table.cell>
	</tr>
	@endforeach
</x-list-table>
