<x-list-table :columns="['ID' => 'admin', 'Name', 'Label', 'Level', 'Actions' => 'actions']" :empty="!isset($groups) || count($groups) === 0" empty-text="No groups listed.">
	@foreach ($groups ?? [] as $group)
	<tr>
		<x-list-table.cell label="ID" admin>{{ $group->id }}</x-list-table.cell>
		<x-list-table.cell label="Name" primary><a href="{{ route('groups.show', $group->id) }}" class="text-primary hover:underline">{{ $group->name }}</a></x-list-table.cell>
		<x-list-table.cell label="Label">{{ $group->label }}</x-list-table.cell>
		<x-list-table.cell label="Level" muted>{{ $group->level }}</x-list-table.cell>
		<x-list-table.cell actions>
			@can('edit_group')
			<a href="{{ route('groups.edit', $group->id) }}" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Edit" aria-label="Edit"><i class="bi bi-pencil text-primary" aria-hidden="true"></i></a>
			<form action="{{ route('groups.destroy', $group->id) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete this group?">
				@csrf
				@method('DELETE')
				<button type="submit" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Delete" aria-label="Delete"><i class="bi bi-trash text-destructive" aria-hidden="true"></i></button>
			</form>
			@endcan
		</x-list-table.cell>
	</tr>
	@endforeach
</x-list-table>
