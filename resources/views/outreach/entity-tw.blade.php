@extends('layouts.app-tw')

@section('title', 'Write to '.$entity->name)

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: write to one page. Nothing is sent from here: the message goes from the admin's own mail app or Instagram. --}}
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
    $showAddress = fn ($m) => $m->channel === 'instagram' ? '@'.$m->address : $m->address;
@endphp
<x-page-header>
    <x-slot:title>
        Write to <a href="{{ route('entities.show', ['entity' => $entity->slug]) }}" class="hover:underline">{{ $entity->name }}</a>
    </x-slot:title>
    {{ $entity->roles->pluck('name')->implode(', ') ?: 'No roles' }} · {{ $entity->entityStatus?->name }}
    <x-slot:actions>
        <form method="POST" action="{{ route('outreach.entities.discover', ['entity' => $entity->slug]) }}">
            @csrf
            <x-ui.button type="submit" variant="outline">Find contacts</x-ui.button>
        </form>
    </x-slot:actions>
</x-page-header>

@include('outreach.partials.tabs-tw', ['active' => 'todo'])

@if ($draft && $ready)
<section class="card-tw p-6 mb-6 space-y-4 border-primary/50" aria-labelledby="ready-heading">
    <h2 id="ready-heading" class="text-lg font-semibold">Ready to send</h2>
    <p class="text-sm text-muted-foreground">
        {{ $channelLabels[$draft->channel] ?? $draft->channel }} to <span class="text-foreground break-all">{{ $showAddress($draft) }}</span>.
        @if ($canSend)
            Send it from here, or send it yourself and then click "I sent it".
        @else
            Send it yourself, then click "I sent it".
        @endif
    </p>

    @if ($draft->channel === 'email' && $draft->subject)
        <p class="text-sm"><span class="text-muted-foreground">Subject:</span> {{ $draft->subject }}</p>
    @endif

    <div class="space-y-2">
        <x-ui.label for="draft-body">Message</x-ui.label>
        <x-ui.textarea id="draft-body" rows="8" readonly :value="$draft->body" />
    </div>

    @if ($claimUrl)
        <p class="text-sm"><span class="text-muted-foreground">Claim link:</span> <span class="break-all">{{ $claimUrl }}</span>
            <span class="text-muted-foreground">(works until {{ $draft->claim_expires_at?->format('j M Y') }})</span></p>
    @endif

    @if ($ready['tooLong'])
        <p class="text-sm text-warning">This message is too long for a mail link: copy the text instead and paste it into the message. The link below fills in the address and subject only.</p>
    @endif

    <div class="flex flex-wrap items-center gap-3">
        {{-- Route::has guard: outreach.messages.send was added in #2567, and a
             stale route cache in the window just after a deploy left this admin
             page calling an unregistered route and fataling with "Route
             [outreach.messages.send] not defined" (EVENTREPO-104). Hide the
             Send button until the route resolves; the mail-app and copy
             alternatives below don't depend on it, so the page survives. Mirrors
             the public-page guard added for wrapped.site in #2577. --}}
        @if ($canSend && Route::has('outreach.messages.send'))
            <form method="POST" action="{{ route('outreach.messages.send', $draft) }}"
                  data-confirm="Send this email to {{ $draft->address }}?" data-confirm-button="Send">
                @csrf
                <x-ui.button type="submit">Send email</x-ui.button>
            </form>
        @endif
        @if ($draft->channel === 'email')
            <x-ui.button :href="$ready['mailto']" :variant="$canSend ? 'outline' : 'default'">Open in mail app</x-ui.button>
            <x-ui.button type="button" variant="outline" data-outreach-copy="{{ $draft->body }}">Copy message</x-ui.button>
        @else
            <x-ui.button :href="$ready['instagramUrl']" target="_blank" rel="noopener noreferrer" data-outreach-copy="{{ $draft->body }}">Copy and open Instagram</x-ui.button>
        @endif
        <form method="POST" action="{{ route('outreach.messages.sent', $draft) }}">
            @csrf
            <x-ui.button type="submit" variant="secondary">I sent it</x-ui.button>
        </form>
        <form method="POST" action="{{ route('outreach.messages.destroy', $draft) }}"
              data-confirm="Discard this draft?" data-confirm-button="Discard">
            @csrf
            @method('DELETE')
            <x-ui.button type="submit" variant="ghost">Discard</x-ui.button>
        </form>
    </div>
</section>
@endif

@if ($doNotContact)
    <div class="card-tw p-4 mb-6 border-destructive/50" role="status">
        <p class="font-semibold text-destructive">Do not contact</p>
        <p class="text-sm text-muted-foreground">
            Since {{ $entity->outreach->do_not_contact_at->format('j M Y') }}.
            @if ($entity->outreach->do_not_contact_note)
                {{ $entity->outreach->do_not_contact_note }}
            @endif
        </p>
        <form method="POST" action="{{ route('outreach.entities.allow-contact', ['entity' => $entity->slug]) }}" class="mt-3"
              data-confirm="Allow writing to {{ $entity->name }} again? An email address that opted out stays opted out." data-confirm-button="Allow contact">
            @csrf
            <x-ui.button type="submit" variant="outline" size="sm">Allow contact again</x-ui.button>
        </form>
    </div>
@elseif (empty($channels))
    <x-empty-state icon="bi-send" boxed>
        No email contact or usable Instagram account for this page yet.
    </x-empty-state>
@else
    @if ($lastSent)
        <div class="card-tw p-4 mb-6 border-warning/50" role="status">
            <p class="text-sm text-warning">
                Already written to: {{ $channelLabels[$lastSent->channel] ?? $lastSent->channel }} {{ $showAddress($lastSent) }}
                on {{ ($lastSent->sent_at ?? $lastSent->created_at)->format('j M Y') }}, {{ mb_strtolower($statusLabels[$lastSent->status] ?? $lastSent->status) }}.
            </p>
        </div>
    @endif

    <section class="card-tw p-6 mb-6 space-y-6 max-w-3xl" aria-labelledby="write-heading">
        <h2 id="write-heading" class="text-lg font-semibold">New message</h2>

        <div class="space-y-2">
            <p class="text-sm font-medium">Send to</p>
            <ul class="flex flex-wrap gap-2">
                @foreach ($channels as $option)
                    @php
                        $isCurrent = $current && $option['channel'] === $current['channel'] && $option['address'] === $current['address'];
                        $query = array_filter([
                            'entity' => $entity->slug,
                            'channel' => $option['channel'],
                            'address' => $option['address'],
                            'follow_up_of' => $followUpOf?->id,
                        ]);
                    @endphp
                    <li>
                        <a href="{{ route('outreach.entities.show', $query) }}" @class([
                            'inline-flex items-center gap-2 px-3 py-2 text-sm rounded-lg border transition-colors break-all',
                            'bg-primary text-primary-foreground border-primary' => $isCurrent,
                            'border-border text-muted-foreground hover:text-foreground' => !$isCurrent,
                        ]) @if ($isCurrent) aria-current="true" @endif>
                            <i class="bi {{ $option['channel'] === 'instagram' ? 'bi-instagram' : 'bi-envelope' }}" aria-hidden="true"></i>
                            {{ $option['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>

        @if ($templates->isNotEmpty())
        <form method="GET" action="{{ route('outreach.entities.show', ['entity' => $entity->slug]) }}" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="channel" value="{{ $current['channel'] }}">
            <input type="hidden" name="address" value="{{ $current['address'] }}">
            @if ($followUpOf)
                <input type="hidden" name="follow_up_of" value="{{ $followUpOf->id }}">
            @endif
            <x-ui.form-group name="template" label="Template" class="flex-1 min-w-48">
                <x-ui.select name="template" id="template" data-outreach-autosubmit>
                    @foreach ($templates as $option)
                        <option value="{{ $option->id }}" @selected($template && $template->id === $option->id)>{{ $option->name }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.form-group>
            <x-ui.button type="submit" variant="outline">Use template</x-ui.button>
        </form>
        @endif

        <form method="POST" action="{{ route('outreach.messages.store', ['entity' => $entity->slug]) }}" class="space-y-6">
            @csrf
            <input type="hidden" name="channel" value="{{ $current['channel'] }}">
            <input type="hidden" name="address" value="{{ $current['address'] }}">
            @if ($template)
                <input type="hidden" name="outreach_template_id" value="{{ $template->id }}">
            @endif
            @if ($followUpOf)
                <input type="hidden" name="follow_up_of_id" value="{{ $followUpOf->id }}">
                <p class="text-sm text-muted-foreground">Following up the message of {{ ($followUpOf->sent_at ?? $followUpOf->created_at)->format('j M Y') }}.</p>
            @endif

            @if ($current['channel'] === 'email')
            <x-ui.form-group name="subject" label="Subject" :error="$errors->first('subject')" required>
                <x-ui.input name="subject" id="subject" :value="old('subject', $subject)" maxlength="255" required />
            </x-ui.form-group>
            @endif

            @php
                // after a failed submit the old text holds the old marker, so keep that one
                $marker = old('claim_marker', $claimMarker);
                $bodyHelp = 'Edit it as you like. What you save here is what is logged.';
            @endphp
            <x-ui.form-group name="body" label="Message" :error="$errors->first('body')" required :help-text="$bodyHelp">
                <x-ui.textarea name="body" id="body" rows="12" :value="old('body', $body)" required />
            </x-ui.form-group>

            <input type="hidden" name="claim_marker" value="{{ $marker }}">
            <x-ui.form-group name="include_claim_link" :error="$errors->first('include_claim_link')"
                             :help-text="'The link goes where the message says '.$marker.'; without it, that text is removed.'">
                <div class="flex items-center gap-3">
                    <input type="hidden" name="include_claim_link" value="0">
                    <x-ui.checkbox name="include_claim_link" id="include_claim_link" value="1" :checked="(bool) old('include_claim_link', true)" />
                    <x-ui.label for="include_claim_link">Include a personal claim link</x-ui.label>
                </div>
            </x-ui.form-group>

            @if ($lastSent || $errors->has('again'))
            <x-ui.form-group name="again" :error="$errors->first('again')">
                <div class="flex items-center gap-3">
                    <input type="hidden" name="again" value="0">
                    <x-ui.checkbox name="again" id="again" value="1" :checked="(bool) old('again', $followUpOf !== null)" />
                    <x-ui.label for="again">Write to them again</x-ui.label>
                </div>
            </x-ui.form-group>
            @endif

            @error('do_not_contact')
                <p class="text-sm text-destructive">{{ $message }}</p>
            @enderror
            @error('address')
                <p class="text-sm text-destructive">{{ $message }}</p>
            @enderror
            @error('follow_up_of_id')
                <p class="text-sm text-destructive">{{ $message }}</p>
            @enderror

            <x-ui.button type="submit">Prepare</x-ui.button>
        </form>
    </section>
@endif

<section class="mb-6" aria-labelledby="history-heading">
    <h2 id="history-heading" class="text-lg font-semibold mb-3">History</h2>
    @if ($messages->isEmpty())
        <x-empty-state icon="bi-clock-history" compact>Nothing written to this page yet.</x-empty-state>
    @else
        <x-list-table :columns="['Date', 'Channel', 'Address', 'Template', 'Status and notes', 'Actions' => 'actions']">
            @foreach ($messages as $message)
            <tr>
                <x-list-table.cell label="Date" primary>{{ ($message->sent_at ?? $message->created_at)?->format('j M Y') }}</x-list-table.cell>
                <x-list-table.cell label="Channel">{{ $channelLabels[$message->channel] ?? $message->channel }}</x-list-table.cell>
                <x-list-table.cell label="Address"><span class="break-all">{{ $showAddress($message) }}</span></x-list-table.cell>
                <x-list-table.cell label="Template" muted>{{ $message->template?->name ?? '—' }}</x-list-table.cell>
                <x-list-table.cell label="Status and notes">
                    @if ($message->status === 'draft')
                        Draft
                    @else
                        @include('outreach.partials.status-form-tw', ['message' => $message, 'statusLabels' => $statusLabels])
                    @endif
                </x-list-table.cell>
                <x-list-table.cell actions>
                    @if ($message->status === 'draft')
                    <form method="POST" action="{{ route('outreach.messages.sent', $message) }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary" size="sm">I sent it</x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('outreach.messages.destroy', $message) }}"
                          data-confirm="Discard this draft?" data-confirm-button="Discard">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" variant="outline" size="sm">Discard</x-ui.button>
                    </form>
                    @endif
                </x-list-table.cell>
            </tr>
            @endforeach
        </x-list-table>
    @endif
</section>
@stop
