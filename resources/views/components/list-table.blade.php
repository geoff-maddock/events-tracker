{{--
    A list shown as a table (blogs, roles, permissions, …): one look, and under
    640px each row becomes a small card with the column name before each value,
    so nothing scrolls sideways (#2513). The rows go in the slot, their cells
    as <x-list-table.cell>.

        <x-list-table :columns="['ID' => 'admin', 'Name', 'Created', 'Actions' => 'actions']" :empty="$blogs->isEmpty()" empty-text="No blogs listed.">
            @foreach ($blogs as $blog)
            <tr>
                <x-list-table.cell label="ID" admin>{{ $blog->id }}</x-list-table.cell>
                <x-list-table.cell label="Name" primary>…</x-list-table.cell>
                <x-list-table.cell label="Created" muted>…</x-list-table.cell>
                <x-list-table.cell actions>…</x-list-table.cell>
            </tr>
            @endforeach
        </x-list-table>

    columns     a label, or label => 'admin' (a column only admins see: an id, a
                slug) or label => 'actions' (the buttons, on the right). A cell
                marked `admin` or `actions` must match its column.
    items       the page's $listState, on a list that has an <x-list-more>
    empty       true when there are no rows: shows empty-text instead
--}}
@props(['columns', 'empty' => false, 'emptyText' => 'Nothing listed.', 'items' => null])
@php
    $isAdmin = (bool) auth()->user()?->isAdmin();
    $shown = collect($columns)
        ->map(fn ($kind, $label) => is_int($label) ? ['label' => $kind, 'kind' => null] : ['label' => $label, 'kind' => $kind])
        ->reject(fn ($column) => $column['kind'] === 'admin' && !$isAdmin)
        ->values();
@endphp
<div {{ $attributes->class(['card-tw overflow-hidden mb-6']) }}>
	<table class="list-table-tw">
		<thead>
			<tr>
				@foreach ($shown as $column)
				<th scope="col" @class(['text-right' => $column['kind'] === 'actions'])>{{ $column['label'] }}</th>
				@endforeach
			</tr>
		</thead>
		<tbody @if ($items !== null) data-list-items="{{ $items }}" @endif>
			@if ($empty)
			<tr>
				<td colspan="{{ $shown->count() }}" class="list-table-empty-tw">{{ $emptyText }}</td>
			</tr>
			@else
			{{ $slot }}
			@endif
		</tbody>
	</table>
</div>
