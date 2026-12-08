<x-list-table :columns="['ID' => 'admin', 'Name', 'Label', 'Level', 'Actions' => 'actions']" :empty="!isset($permissions) || count($permissions) === 0" empty-text="No permissions listed.">
	@foreach ($permissions ?? [] as $permission)
	<tr>
		<x-list-table.cell label="ID" admin>{{ $permission->id }}</x-list-table.cell>
		<x-list-table.cell label="Name" primary><a href="{{ route('permissions.show', $permission->id) }}" class="text-primary hover:underline">{{ $permission->name }}</a></x-list-table.cell>
		<x-list-table.cell label="Label">{{ $permission->label }}</x-list-table.cell>
		<x-list-table.cell label="Level" muted>{{ $permission->level }}</x-list-table.cell>
		<x-list-table.cell actions>
			@can('edit_permission')
			<a href="{{ route('permissions.edit', $permission->id) }}" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Edit" aria-label="Edit"><i class="bi bi-pencil text-primary" aria-hidden="true"></i></a>
			<form action="{{ route('permissions.destroy', $permission->id) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete this permission?">
				@csrf
				@method('DELETE')
				<button type="submit" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Delete" aria-label="Delete"><i class="bi bi-trash text-destructive" aria-hidden="true"></i></button>
			</form>
			@endcan
		</x-list-table.cell>
	</tr>
	@endforeach
</x-list-table>
