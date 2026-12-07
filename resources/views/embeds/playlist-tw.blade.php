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

    {{-- Exactly one subject renders. The branches are @elseif rather than three
         independent @ifs because @include inherits the caller's scope, so a stray
         $event/$entity left over from a surrounding @foreach must not add a second
         placeholder alongside the one the caller actually asked for. --}}
    @if (isset($event) && is_object($event))
        @php
            // Estimate embed count from the event description URLs + related entity links.
            $expectedEmbedCount = 0;
            $regex = "/\b(?:(?:https|ftp):\/\/|www\.)[-a-z0-9+&@#\/%?=~_|!:,.;]*[-a-z0-9+&@#\/%=~_|]/i";
            preg_match_all($regex, $event->description ?? '', $result);
            foreach (($result[0] ?? []) as $url) {
                if (str_contains($url, 'soundcloud.com') || str_contains($url, 'bandcamp.com')) {
                    $expectedEmbedCount++;
                }
            }
            if ($event->relationLoaded('entities')) {
                foreach ($event->entities as $relatedEntity) {
                    if ($relatedEntity->relationLoaded('links')) {
                        foreach ($relatedEntity->links as $link) {
                            if (str_contains($link->url, 'soundcloud.com') || str_contains($link->url, 'bandcamp.com')) {
                                $expectedEmbedCount++;
                            }
                        }
                    }
                }
            }
        @endphp
        @if ($expectedEmbedCount > 0)
        <x-show-card id="playlist-events-{{ $event->id}}" class="playlist-id" title="Audio" icon="bi-music-note-beamed" data-url="/events/{{ $event->id }}/load-embeds" data-slug="{{ $event->slug }}" data-resource-type="events" data-endpoint="embeds" data-version="{{ \App\Services\Embeds\OembedExtractor::versionFor($event) }}" style="min-height: {{ 80 + $expectedEmbedCount * 148 }}px;">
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
    @elseif (isset($entity) && is_object($entity))
        @php
            // Estimate embed count to reserve space and avoid layout shift when the
            // deferred AJAX response replaces this placeholder. Medium-size iframes
            // render at 120px tall; we add ~28px per embed for the wrapper spacing,
            // plus ~80px for the section header.
            $expectedEmbedCount = 0;
            if ($entity->relationLoaded('links')) {
                foreach ($entity->links as $link) {
                    if (str_contains($link->url, 'soundcloud.com') || str_contains($link->url, 'bandcamp.com')) {
                        $expectedEmbedCount++;
                    }
                }
            }
        @endphp
        @if ($expectedEmbedCount > 0)
        <x-show-card id="playlist-entities-{{ $entity->id}}" class="playlist-id" title="Audio" icon="bi-music-note-beamed" data-url="/entities/{{ $entity->id }}/load-embeds" data-slug="{{ $entity->slug }}" data-resource-type="entities" data-endpoint="embeds" data-version="{{ \App\Services\Embeds\OembedExtractor::versionFor($entity) }}" style="min-height: {{ 80 + $expectedEmbedCount * 148 }}px;">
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
    @elseif (isset($series) && is_object($series))
        @php
            $expectedEmbedCount = 0;
            $regex = "/\b(?:(?:https|ftp):\/\/|www\.)[-a-z0-9+&@#\/%?=~_|!:,.;]*[-a-z0-9+&@#\/%=~_|]/i";
            preg_match_all($regex, $series->description ?? '', $result);
            foreach (($result[0] ?? []) as $url) {
                if (str_contains($url, 'soundcloud.com') || str_contains($url, 'bandcamp.com')) {
                    $expectedEmbedCount++;
                }
            }
            if ($series->relationLoaded('entities')) {
                foreach ($series->entities as $relatedEntity) {
                    if ($relatedEntity->relationLoaded('links')) {
                        foreach ($relatedEntity->links as $link) {
                            if (str_contains($link->url, 'soundcloud.com') || str_contains($link->url, 'bandcamp.com')) {
                                $expectedEmbedCount++;
                            }
                        }
                    }
                }
            }
        @endphp
        @if ($expectedEmbedCount > 0)
        <x-show-card id="playlist-series-{{ $series->id}}" class="playlist-id" title="Audio" icon="bi-music-note-beamed" data-url="/series/{{ $series->id }}/load-embeds" data-slug="{{ $series->slug }}" data-resource-type="series" data-endpoint="embeds" data-version="{{ \App\Services\Embeds\OembedExtractor::versionFor($series) }}" style="min-height: {{ 80 + $expectedEmbedCount * 148 }}px;">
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

@endif
