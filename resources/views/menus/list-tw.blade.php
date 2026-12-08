<x-list-table :columns="['ID' => 'admin', 'Name', 'Slug', 'Parent', 'Visibility', 'Actions' => 'actions']" :empty="!isset($menus) || count($menus) === 0" empty-text="No menus listed.">
	@foreach ($menus ?? [] as $menu)
	<tr>
		<x-list-table.cell label="ID" admin>{{ $menu->id }}</x-list-table.cell>
		<x-list-table.cell label="Name" primary><a href="{{ route('menus.show', $menu->id) }}" class="text-primary hover:underline">{{ $menu->name }}</a></x-list-table.cell>
		<x-list-table.cell label="Slug">{{ $menu->slug }}</x-list-table.cell>
		<x-list-table.cell label="Parent">{{ $menu->menuParent?->name }}</x-list-table.cell>
		<x-list-table.cell label="Visibility">{{ $menu->visibility?->name }}</x-list-table.cell>
		<x-list-table.cell actions>
			@can('edit_menu')
			<a href="{{ route('menus.edit', $menu->id) }}" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Edit" aria-label="Edit"><i class="bi bi-pencil text-primary" aria-hidden="true"></i></a>
			<form action="{{ route('menus.destroy', $menu->id) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete this menu?">
				@csrf
				@method('DELETE')
				<button type="submit" class="p-2 hover:bg-muted rounded-lg transition-colors" title="Delete" aria-label="Delete"><i class="bi bi-trash text-destructive" aria-hidden="true"></i></button>
			</form>
			@endcan
		</x-list-table.cell>
	</tr>
	@endforeach
</x-list-table>
