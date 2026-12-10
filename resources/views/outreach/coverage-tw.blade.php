@extends('layouts.app-tw')

@section('title', 'Outreach coverage')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: how reachable the pages are by email or Instagram. --}}
<x-page-header title="Outreach">
    Active and Inactive pages, by how we can reach them. Draft and Unlisted pages are left out.
</x-page-header>

@include('outreach.partials.tabs-tw', ['active' => 'coverage'])

<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    @foreach (['total' => 'Pages', 'with_email' => 'With an email', 'instagram_only' => 'Instagram only', 'nothing' => 'Nothing yet'] as $key => $label)
        <div class="card-tw p-4">
            <div class="text-2xl font-bold text-foreground tabular-nums">{{ number_format($counts[$key]) }}</div>
            <div class="text-sm text-muted-foreground">{{ $label }}</div>
        </div>
    @endforeach
</div>

<p class="text-sm text-muted-foreground mb-6">
    Of the {{ number_format($counts['nothing']) }} with nothing:
    {{ number_format($counts['nothing_unchecked_links']) }} have links not yet checked,
    {{ number_format($counts['nothing_checked_none']) }} were checked and nothing was found,
    {{ number_format($counts['nothing_no_links']) }} have no links to check.
</p>

<h2 class="text-lg font-semibold text-foreground mb-3">Instagram only</h2>
@if ($instagram->isEmpty())
    <x-empty-state icon="bi-instagram" boxed class="mb-6">No pages with only an Instagram account.</x-empty-state>
@else
    <x-list-table :columns="['Name', 'Instagram', 'Status']">
        @foreach ($instagram as $entity)
        <tr>
            <x-list-table.cell label="Name" primary>
                <a href="{{ route('entities.show', ['entity' => $entity->slug]) }}" class="text-primary hover:underline">{{ $entity->name }}</a>
            </x-list-table.cell>
            <x-list-table.cell label="Instagram">{{ '@'.ltrim($entity->instagram_username, '@') }}</x-list-table.cell>
            <x-list-table.cell label="Status" muted>{{ $entity->entityStatus?->name }}</x-list-table.cell>
        </tr>
        @endforeach
    </x-list-table>
    <div class="mb-6">{!! $instagram->onEachSide(2)->links('vendor.pagination.tailwind') !!}</div>
@endif

<h2 class="text-lg font-semibold text-foreground mb-3">Nothing yet</h2>
@if ($nothing->isEmpty())
    <x-empty-state icon="bi-check-circle" boxed>Every page has an email or an Instagram account.</x-empty-state>
@else
    <x-list-table :columns="['Name', 'Contact search', 'Status', 'Search' => 'actions']">
        @foreach ($nothing as $entity)
        <tr>
            <x-list-table.cell label="Name" primary>
                <a href="{{ route('entities.show', ['entity' => $entity->slug]) }}" class="text-primary hover:underline">{{ $entity->name }}</a>
            </x-list-table.cell>
            <x-list-table.cell label="Contact search">
                @if ($entity->links_count === 0)
                    No links
                @elseif ($entity->outreach?->discovery_checked_at && $entity->outreach->discovery_status === \App\Models\EntityOutreach::DISCOVERY_ERROR)
                    Search failed
                @elseif ($entity->outreach?->discovery_checked_at && $entity->outreach->discovery_status === \App\Models\EntityOutreach::DISCOVERY_BLOCKED)
                    Site blocks searches
                @elseif ($entity->outreach?->discovery_checked_at)
                    Checked, none found
                @else
                    Not checked
                @endif
            </x-list-table.cell>
            <x-list-table.cell label="Status" muted>{{ $entity->entityStatus?->name }}</x-list-table.cell>
            <x-list-table.cell actions>
                @if ($entity->links_count > 0)
                <form method="POST" action="{{ route('outreach.entities.discover', ['entity' => $entity->slug]) }}">
                    @csrf
                    <x-ui.button type="submit" variant="outline" size="sm">Find contacts</x-ui.button>
                </form>
                @endif
            </x-list-table.cell>
        </tr>
        @endforeach
    </x-list-table>
    <div class="mb-6">{!! $nothing->onEachSide(2)->links('vendor.pagination.tailwind') !!}</div>
@endif
@stop
