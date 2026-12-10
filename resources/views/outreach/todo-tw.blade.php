@extends('layouts.app-tw')

@section('title', 'Outreach')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: who to write to next. Nothing is sent from here. --}}
<x-page-header title="Outreach">
    Pages nobody manages yet that we have a way to reach, the most popular first.
</x-page-header>

@include('outreach.partials.tabs-tw', ['active' => 'todo'])

<div class="card-tw p-4 mb-6">
    <form method="GET" action="{{ route('outreach.todo') }}" class="flex flex-wrap items-end gap-4">
        <div>
            <label for="outreach-channel" class="block text-sm text-muted-foreground mb-1">Channel</label>
            <x-ui.select id="outreach-channel" name="channel">
                <option value="">Any</option>
                <option value="email" @selected($channel === 'email')>Email</option>
                <option value="instagram" @selected($channel === 'instagram')>Instagram</option>
            </x-ui.select>
        </div>
        <div>
            <label for="outreach-role" class="block text-sm text-muted-foreground mb-1">Role</label>
            <x-ui.select id="outreach-role" name="role">
                <option value="">Any</option>
                @foreach ($roles as $name)
                    <option value="{{ $name }}" @selected(mb_strtolower($role) === mb_strtolower($name))>{{ $name }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="flex-1 min-w-48">
            <label for="outreach-tag" class="block text-sm text-muted-foreground mb-1">Tag</label>
            <x-ui.input type="search" id="outreach-tag" name="tag" value="{{ $tag }}" placeholder="Tag name or slug" />
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit">Show</x-ui.button>
            <a href="{{ route('outreach.todo') }}" class="px-4 py-2 text-sm text-muted-foreground hover:text-foreground transition-colors">Reset</a>
        </div>
    </form>
</div>

@if ($entities->isEmpty())
    <x-empty-state icon="bi-send" boxed>Nobody left to write to with these filters.</x-empty-state>
@else
    <x-list-table :columns="['Name', 'Roles', 'Reach', 'Status', 'Popularity', 'Message' => 'actions']">
        @foreach ($entities as $entity)
        <tr>
            <x-list-table.cell label="Name" primary>
                <a href="{{ route('entities.show', ['entity' => $entity->slug]) }}" class="text-primary hover:underline">{{ $entity->name }}</a>
            </x-list-table.cell>
            <x-list-table.cell label="Roles">{{ $entity->roles->pluck('name')->implode(', ') ?: '—' }}</x-list-table.cell>
            <x-list-table.cell label="Reach">
                @php
                    $emails = $entity->contacts->pluck('email')->filter()->unique()->values();
                    $handle = trim((string) $entity->instagram_username) !== '' ? '@'.ltrim($entity->instagram_username, '@') : null;
                @endphp
                @foreach ($emails as $address)
                    <div>{{ $address }}</div>
                @endforeach
                @if ($handle)
                    <div>{{ $handle }}</div>
                @endif
            </x-list-table.cell>
            <x-list-table.cell label="Status" muted>{{ $entity->entityStatus?->name }}</x-list-table.cell>
            <x-list-table.cell label="Popularity" muted>{{ number_format((float) $entity->popularity_score) }}</x-list-table.cell>
            <x-list-table.cell actions>
                @if (Route::has('outreach.entities.discover'))
                <form method="POST" action="{{ route('outreach.entities.discover', ['entity' => $entity->slug]) }}">
                    @csrf
                    <x-ui.button type="submit" variant="outline">Find contacts</x-ui.button>
                </form>
                @endif
                <x-ui.button variant="secondary" href="{{ Route::has('outreach.entities.show') ? route('outreach.entities.show', ['entity' => $entity->slug]) : route('entities.show', ['entity' => $entity->slug]) }}">Message</x-ui.button>
            </x-list-table.cell>
        </tr>
        @endforeach
    </x-list-table>

    <div class="mb-6">{!! $entities->onEachSide(2)->links('vendor.pagination.tailwind') !!}</div>
@endif
@stop
