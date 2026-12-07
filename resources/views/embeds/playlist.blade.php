@if (isset($embeds) && count($embeds) > 0)

<x-show-card title="Audio" icon="bi-music-note-beamed">
    <div class="space-y-4">
        @foreach ($embeds as $embed)
        <div class="rounded-md overflow-hidden">
            {!! $embed !!}
        </div>
        @endforeach
    </div>
</x-show-card>

@else

    {{-- @elseif, not three independent @ifs: @include inherits the caller's scope, so a
         stray $event/$entity from a surrounding @foreach must not render a second
         placeholder alongside the subject the caller actually passed. --}}
    @if (isset($event) && is_object($event))
        <x-show-card id="playlist-events-{{ $event->id}}" class="playlist-id" title="Audio" icon="bi-music-note-beamed" data-url="/events/{{ $event->id }}/load-embeds" data-slug="{{ $event->slug }}" data-resource-type="events" data-endpoint="embeds" data-version="{{ \App\Services\Embeds\OembedExtractor::versionFor($event) }}">
            <div data-embed-body class="space-y-4">
            <div class="flex items-center justify-center py-8">
                <div class="load-spinner">
                    <div class="double-bounce1"></div>
                    <div class="double-bounce2"></div>
                </div>
            </div>
            </div>
        </x-show-card>
    @elseif (isset($entity) && is_object($entity))
        <x-show-card id="playlist-entities-{{ $entity->id}}" class="playlist-id" title="Audio" icon="bi-music-note-beamed" data-url="/entities/{{ $entity->id }}/load-embeds" data-slug="{{ $entity->slug }}" data-resource-type="entities" data-endpoint="embeds" data-version="{{ \App\Services\Embeds\OembedExtractor::versionFor($entity) }}">
            <div data-embed-body class="space-y-4">
            <div class="flex items-center justify-center py-8">
                <div class="load-spinner">
                    <div class="double-bounce1"></div>
                    <div class="double-bounce2"></div>
                </div>
            </div>
            </div>
        </x-show-card>
    @elseif (isset($series) && is_object($series))
        <x-show-card id="playlist-series-{{ $series->id}}" class="playlist-id" title="Audio" icon="bi-music-note-beamed" data-url="/series/{{ $series->id }}/load-embeds" data-slug="{{ $series->slug }}" data-resource-type="series" data-endpoint="embeds" data-version="{{ \App\Services\Embeds\OembedExtractor::versionFor($series) }}">
            <div data-embed-body class="space-y-4">
            <div class="flex items-center justify-center py-8">
                <div class="load-spinner">
                    <div class="double-bounce1"></div>
                    <div class="double-bounce2"></div>
                </div>
            </div>
            </div>
        </x-show-card>
    @endif

@endif
