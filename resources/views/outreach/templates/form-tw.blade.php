@extends('layouts.app-tw')

@section('title', $template->exists ? 'Edit template' : 'New template')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: one outreach message template. --}}
<x-page-header :title="$template->exists ? 'Edit template' : 'New template'">
    Placeholders are filled in when a message is prepared for a page.
</x-page-header>

@include('outreach.partials.tabs-tw', ['active' => 'templates'])

@php
    $placeholders = collect(\App\Models\OutreachTemplate::PLACEHOLDERS)->map(fn ($p) => '{{'.$p.'}}')->implode(', ');
@endphp
<div class="card-tw p-6 max-w-3xl">
    <form method="POST" action="{{ $template->exists ? route('outreach.templates.update', ['template' => $template->id]) : route('outreach.templates.store') }}" class="space-y-6">
        @csrf
        @if ($template->exists)
            @method('PUT')
        @endif

        <x-ui.form-group name="name" label="Name" :error="$errors->first('name')" required>
            <x-ui.input name="name" id="name" :value="old('name', $template->name)" maxlength="100" required />
        </x-ui.form-group>

        <x-ui.form-group name="channel" label="Channel" :error="$errors->first('channel')" required>
            <x-ui.select name="channel" id="channel">
                @foreach (['email' => 'Email', 'instagram' => 'Instagram'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('channel', $template->channel) === $value)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
        </x-ui.form-group>

        <x-ui.form-group name="subject" label="Subject" help-text="Email only" :error="$errors->first('subject')">
            <x-ui.input name="subject" id="subject" :value="old('subject', $template->subject)" maxlength="150" />
        </x-ui.form-group>

        <x-ui.form-group name="body" label="Body" :help-text="'Placeholders: '.$placeholders" :error="$errors->first('body')" required>
            <x-ui.textarea name="body" id="body" rows="12" :value="old('body', $template->body)" required />
        </x-ui.form-group>

        <div class="flex items-center gap-3">
            <input type="hidden" name="is_follow_up" value="0">
            <x-ui.checkbox name="is_follow_up" id="is_follow_up" value="1" :checked="(bool) old('is_follow_up', $template->is_follow_up)" />
            <x-ui.label for="is_follow_up">This is a follow-up message</x-ui.label>
        </div>

        <x-ui.form-group name="sort" label="Sort" help-text="Lower numbers come first within a channel." :error="$errors->first('sort')">
            <x-ui.input type="number" name="sort" id="sort" min="0" :value="old('sort', $template->sort)" />
        </x-ui.form-group>

        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button type="submit">Save template</x-ui.button>
            <x-ui.button :href="route('outreach.templates.index')" variant="outline">Cancel</x-ui.button>
        </div>
    </form>
</div>
@endsection
