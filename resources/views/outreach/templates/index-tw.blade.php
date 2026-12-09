@extends('layouts.app-tw')

@section('title', 'Outreach templates')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: the message templates the send helper fills in for one page. --}}
<x-page-header title="Outreach">
    The messages the send helper fills in. Nothing is sent from here.
    <x-slot:actions>
        <x-ui.button :href="route('outreach.templates.create')">New template</x-ui.button>
    </x-slot:actions>
</x-page-header>

@include('outreach.partials.tabs-tw', ['active' => 'templates'])

<x-list-table :columns="['Name', 'Channel', 'Follow-up', 'Sort', 'Actions' => 'actions']" :empty="$templates->isEmpty()" empty-text="No templates yet.">
    @foreach ($templates as $template)
    <tr>
        <x-list-table.cell label="Name" primary>{{ $template->name }}</x-list-table.cell>
        <x-list-table.cell label="Channel">{{ $template->channel === 'instagram' ? 'Instagram' : 'Email' }}</x-list-table.cell>
        <x-list-table.cell label="Follow-up">{{ $template->is_follow_up ? 'Yes' : 'No' }}</x-list-table.cell>
        <x-list-table.cell label="Sort" muted>{{ $template->sort }}</x-list-table.cell>
        <x-list-table.cell actions>
            <div class="flex items-center justify-end gap-2">
                <x-ui.button :href="route('outreach.templates.edit', ['template' => $template->id])" variant="outline" size="sm">Edit</x-ui.button>
                <form method="POST" action="{{ route('outreach.templates.destroy', ['template' => $template->id]) }}" data-confirm="Delete the template &quot;{{ $template->name }}&quot;? Messages already prepared with it are kept.">
                    @csrf
                    @method('DELETE')
                    <x-ui.button type="submit" variant="secondary" size="sm">Delete</x-ui.button>
                </form>
            </div>
        </x-list-table.cell>
    </tr>
    @endforeach
</x-list-table>
@endsection
