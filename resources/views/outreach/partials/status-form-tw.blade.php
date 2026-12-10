{{--
    The per-row form that sets a logged message's status and notes (the log
    and the send helper's history). Not for a draft: that is sent or
    discarded from the send helper. Choosing "Declined" asks first: outreach.js
    turns on the data-confirm handler for it.

    $message       OutreachMessage
    $statusLabels  array  status => label
--}}
<form method="POST" action="{{ route('outreach.messages.update', $message) }}" class="flex flex-wrap items-center gap-2 min-w-64"
      data-outreach-status="{{ $message->status }}"
      data-outreach-decline-confirm="This hides the page from outreach and stops all automatic mail to it.{{ $message->channel === 'email' ? ' '.$message->address.' is opted out of it for good.' : '' }}"
      data-confirm-title="Mark as declined?" data-confirm-button="Decline">
    @csrf
    @method('PATCH')
    <x-ui.label for="status-{{ $message->id }}" class="sr-only">Status</x-ui.label>
    <div class="w-36">
        <x-ui.select name="status" id="status-{{ $message->id }}">
            @foreach ($statusLabels as $value => $label)
                @continue($value === 'draft')
                <option value="{{ $value }}" @selected($message->status === $value)>{{ $label }}</option>
            @endforeach
        </x-ui.select>
    </div>
    <x-ui.label for="notes-{{ $message->id }}" class="sr-only">Notes</x-ui.label>
    <div class="flex-1 min-w-32">
        <x-ui.input name="notes" id="notes-{{ $message->id }}" :value="$message->notes" maxlength="2000" placeholder="Notes" />
    </div>
    <x-ui.button type="submit" variant="outline" size="sm">Save</x-ui.button>
</form>
