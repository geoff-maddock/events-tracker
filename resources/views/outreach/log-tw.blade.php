@extends('layouts.app-tw')

@section('title', 'Outreach log')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: every message logged from the send helper. Nothing is sent from here. --}}
@php
    $statusLabels = [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'replied' => 'Replied',
        'claimed' => 'Claimed',
        'updated' => 'Updated',
        'declined' => 'Declined',
        'no_response' => 'No response',
    ];
    $channelLabels = ['email' => 'Email', 'instagram' => 'Instagram'];
@endphp
<x-page-header title="Outreach log">
    Every message written from the send helper, newest first. Mark what came of each one.
</x-page-header>

@include('outreach.partials.tabs-tw', ['active' => 'log'])

<div class="card-tw p-4 mb-6">
    <form method="GET" action="{{ route('outreach.log') }}" class="flex flex-wrap items-end gap-4">
        <div>
            <label for="log-status" class="block text-sm text-muted-foreground mb-1">Status</label>
            <x-ui.select id="log-status" name="status">
                <option value="">Any</option>
                @foreach ($statusLabels as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
                <option value="claimed_updated" @selected($status === 'claimed_updated')>Claimed or updated</option>
            </x-ui.select>
        </div>
        <div>
            <label for="log-channel" class="block text-sm text-muted-foreground mb-1">Channel</label>
            <x-ui.select id="log-channel" name="channel">
                <option value="">Any</option>
                <option value="email" @selected($channel === 'email')>Email</option>
                <option value="instagram" @selected($channel === 'instagram')>Instagram</option>
            </x-ui.select>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit">Show</x-ui.button>
            <a href="{{ route('outreach.log') }}" class="px-4 py-2 text-sm text-muted-foreground hover:text-foreground transition-colors">Reset</a>
        </div>
    </form>
</div>

@if ($messages->isEmpty())
    <x-empty-state icon="bi-journal-text" boxed>No messages logged with these filters.</x-empty-state>
@else
    <p class="text-sm text-muted-foreground mb-3">{{ number_format($messages->total()) }} {{ $messages->total() === 1 ? 'message' : 'messages' }}</p>

    <x-list-table :columns="['Page', 'Channel', 'Address', 'Template', 'Sent', 'Status and notes']">
        @foreach ($messages as $message)
        <tr>
            <x-list-table.cell label="Page" primary>
                <a href="{{ route('outreach.entities.show', ['entity' => $message->entity->slug]) }}" class="text-primary hover:underline">{{ $message->entity->name }}</a>
            </x-list-table.cell>
            <x-list-table.cell label="Channel">{{ $channelLabels[$message->channel] ?? $message->channel }}</x-list-table.cell>
            <x-list-table.cell label="Address">
                <span class="break-all">{{ $message->channel === 'instagram' ? '@'.$message->address : $message->address }}</span>
            </x-list-table.cell>
            <x-list-table.cell label="Template" muted>{{ $message->template?->name ?? '—' }}</x-list-table.cell>
            <x-list-table.cell label="Sent" muted>
                {{ $message->sent_at?->format('j M Y') ?? '—' }}
                @if ($message->sent_via === 'app')
                    <span class="block text-xs">from the app</span>
                @endif
            </x-list-table.cell>
            <x-list-table.cell label="Status and notes">
                @if ($message->status === 'draft')
                    Draft · <a href="{{ route('outreach.entities.show', ['entity' => $message->entity->slug]) }}" class="text-primary hover:underline">open in the send helper</a>
                @else
                    @include('outreach.partials.status-form-tw', ['message' => $message, 'statusLabels' => $statusLabels])
                @endif
            </x-list-table.cell>
        </tr>
        @endforeach
    </x-list-table>

    <div class="mb-6">{!! $messages->onEachSide(2)->links('vendor.pagination.tailwind') !!}</div>
@endif
@stop
