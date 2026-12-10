@extends('layouts.app-tw')

@section('title', 'Outreach review')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: addresses contact discovery found. Only Accept makes a contact, and it gets no automatic mail until they get in touch. --}}
@php
    $foundVia = [
        'mailto' => 'Email link',
        'jsonld' => 'Page data',
        'cfemail' => 'Protected email',
        'text' => 'Page text',
        'obfuscated' => 'Spelled out',
    ];
@endphp
<x-page-header title="Outreach">
    Addresses found on the pages' own sites. Accept adds one as a public contact; it gets no automatic mail until they get in touch.
</x-page-header>

@include('outreach.partials.tabs-tw', ['active' => 'review'])

@if ($suggestions->isEmpty())
    <x-empty-state icon="bi-inbox" boxed>Nothing waiting for review.</x-empty-state>
@else
    <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
        <p class="text-sm text-muted-foreground">{{ number_format($suggestions->total()) }} waiting, oldest first.</p>
        <form method="POST" action="{{ route('outreach.suggestions.reject-shown') }}"
              data-confirm="Reject the {{ $suggestions->count() }} addresses shown on this page?"
              data-confirm-button="Reject them">
            @csrf
            @foreach ($suggestions as $suggestion)
                <input type="hidden" name="ids[]" value="{{ $suggestion->id }}">
            @endforeach
            <x-ui.button type="submit" variant="outline" size="sm">Reject all shown</x-ui.button>
        </form>
    </div>

    <x-list-table :columns="['Page', 'Address', 'Found', 'Context', 'Decision' => 'actions']">
        @foreach ($suggestions as $suggestion)
        @php
            $others = $shared[$suggestion->id] ?? collect();
            $source = \App\Models\Link::isWebUrl($suggestion->source_url) ? $suggestion->source_url : null;
        @endphp
        <tr>
            <x-list-table.cell label="Page" primary>
                <a href="{{ route('entities.show', ['entity' => $suggestion->entity->slug]) }}" class="text-primary hover:underline">{{ $suggestion->entity->name }}</a>
            </x-list-table.cell>
            <x-list-table.cell label="Address">
                <div class="break-all">{{ $suggestion->email }}</div>
                @if ($reviewer->isShared($others))
                    <div class="mt-1 text-xs text-warning">
                        <span class="font-semibold">Shared address</span>, also on
                        @foreach ($others as $other)
                            <a href="{{ route('entities.show', ['entity' => $other->slug]) }}" class="hover:underline">{{ $other->name }}</a>@if (!$loop->last), @endif
                        @endforeach
                    </div>
                @endif
            </x-list-table.cell>
            <x-list-table.cell label="Found" muted>
                <div>{{ $foundVia[$suggestion->found_via] ?? $suggestion->found_via }}</div>
                @if ($source)
                    <a href="{{ $source }}" rel="nofollow noopener noreferrer" target="_blank" class="text-primary hover:underline break-all">{{ \Illuminate\Support\Str::limit($source, 60) }}</a>
                @else
                    <span class="break-all">{{ \Illuminate\Support\Str::limit($suggestion->source_url, 60) }}</span>
                @endif
            </x-list-table.cell>
            <x-list-table.cell label="Context" muted>{{ $suggestion->snippet }}</x-list-table.cell>
            <x-list-table.cell actions>
                <form method="POST" action="{{ route('outreach.suggestions.accept', $suggestion) }}">
                    @csrf
                    <x-ui.button type="submit" size="sm">Accept</x-ui.button>
                </form>
                <form method="POST" action="{{ route('outreach.suggestions.reject', $suggestion) }}">
                    @csrf
                    <x-ui.button type="submit" variant="secondary" size="sm">Reject</x-ui.button>
                </form>
                <form method="POST" action="{{ route('outreach.suggestions.reject', $suggestion) }}"
                      data-confirm="Never suggest {{ $suggestion->email }} for any page?"
                      data-confirm-button="Reject everywhere">
                    @csrf
                    <input type="hidden" name="everywhere" value="1">
                    <x-ui.button type="submit" variant="outline" size="sm">Reject everywhere</x-ui.button>
                </form>
            </x-list-table.cell>
        </tr>
        @endforeach
    </x-list-table>

    <div class="mb-6">{!! $suggestions->onEachSide(2)->links('vendor.pagination.tailwind') !!}</div>
@endif
@stop
