@extends('layouts.app-tw')

@section('title', 'Outreach follow-ups')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: messages sent a while ago with no answer logged. Nothing is sent from here. --}}
@php
    $channelLabels = ['email' => 'Email', 'instagram' => 'Instagram'];
    $days = (int) config('outreach.follow_up_days');
@endphp
<x-page-header title="Follow-ups">
    Messages sent more than {{ $days }} days ago with no answer and nothing sent since, the oldest first.
</x-page-header>

@include('outreach.partials.tabs-tw', ['active' => 'follow-ups'])

@if ($messages->isEmpty())
    <x-empty-state icon="bi-hourglass-split" boxed>No follow-ups due.</x-empty-state>
@else
    <x-list-table :columns="['Page', 'Channel', 'Address', 'Sent', 'Waiting', 'Actions' => 'actions']">
        @foreach ($messages as $message)
        @php
            $waiting = (int) $message->sent_at->copy()->startOfDay()->diffInDays(now()->startOfDay());
        @endphp
        <tr>
            <x-list-table.cell label="Page" primary>
                <a href="{{ route('outreach.entities.show', ['entity' => $message->entity->slug]) }}" class="text-primary hover:underline">{{ $message->entity->name }}</a>
            </x-list-table.cell>
            <x-list-table.cell label="Channel">{{ $channelLabels[$message->channel] ?? $message->channel }}</x-list-table.cell>
            <x-list-table.cell label="Address">
                <span class="break-all">{{ $message->channel === 'instagram' ? '@'.$message->address : $message->address }}</span>
            </x-list-table.cell>
            <x-list-table.cell label="Sent" muted>{{ $message->sent_at->format('j M Y') }}</x-list-table.cell>
            <x-list-table.cell label="Waiting" muted>{{ $waiting }} {{ $waiting === 1 ? 'day' : 'days' }}</x-list-table.cell>
            <x-list-table.cell actions>
                <x-ui.button variant="secondary" size="sm" href="{{ route('outreach.entities.show', ['entity' => $message->entity->slug, 'follow_up_of' => $message->id]) }}">Write follow-up</x-ui.button>
                <form method="POST" action="{{ route('outreach.messages.update', $message) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="replied">
                    <x-ui.button type="submit" variant="outline" size="sm">Replied</x-ui.button>
                </form>
                <form method="POST" action="{{ route('outreach.messages.update', $message) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="no_response">
                    <x-ui.button type="submit" variant="ghost" size="sm">No response</x-ui.button>
                </form>
            </x-list-table.cell>
        </tr>
        @endforeach
    </x-list-table>

    <div class="mb-6">{!! $messages->onEachSide(2)->links('vendor.pagination.tailwind') !!}</div>
@endif
@stop
