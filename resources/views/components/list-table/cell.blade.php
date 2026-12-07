{{--
    A cell of <x-list-table>.

    label    the column's name, shown before the value once rows stack on a phone
    primary  the row's name: larger, and without its label on a phone
    muted    a secondary value (a date, a number)
    admin    only admins see it; its column must be marked 'admin' too
    actions  the row's buttons, kept on the right
--}}
@props(['label' => null, 'primary' => false, 'muted' => false, 'admin' => false, 'actions' => false])
@if (!$admin || auth()->user()?->isAdmin())
<td @if ($label && !$primary && !$actions) data-label="{{ $label }}" @endif
	{{ $attributes->class(['list-table-primary-tw' => $primary, 'list-table-actions-tw' => $actions, 'text-muted-foreground' => $muted || $admin]) }}>
	@if ($actions)
	<div class="flex items-center justify-end gap-2">{{ $slot }}</div>
	@else
	{{ $slot }}
	@endif
</td>
@endif
