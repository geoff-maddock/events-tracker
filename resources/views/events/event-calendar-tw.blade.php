@extends('layouts.app-tw')

@section('title','Event Calendar')

@section('calendar.include')
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js" onerror="this.dataset.failed = 1"></script>
@endsection

@section('select2.include')
<!-- Select2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" />
@endsection

@section('content')
<div class="w-full">
    <x-page-header>
    	<x-slot:title>Events Calendar
            @if(isset($slug))
                <span class="text-primary">/ {{ $slug }}</span>
            @endif
            @if(isset($tag))
                <span class="text-primary">/ {{ $tag->name }}</span>
            @endif
            @if(isset($related))
                <span class="text-primary">/ {{ $related->name }}</span>
            @endif</x-slot:title>
    	<x-slot:actions>
            <a href="{!! URL::route('events.create') !!}" class="inline-flex items-center px-3 sm:px-4 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors">
                <i class="bi bi-plus-lg mr-2"></i>
                <x-short-label short="Add">Add Event</x-short-label>
            </a>
            <div class="ml-auto self-stretch relative" id="actions-menu-container">
                <button id="actions-menu-btn" class="h-full inline-flex items-center px-3 py-2 bg-card border border-border text-muted-foreground rounded-lg hover:bg-accent transition-colors text-sm" aria-haspopup="true" aria-expanded="false" aria-controls="actions-menu-dropdown" aria-label="More actions" title="More actions">
                    <i class="bi bi-three-dots" aria-hidden="true"></i>
                </button>
                <div id="actions-menu-dropdown" class="hidden absolute right-0 mt-1 w-44 bg-card border border-border rounded-lg shadow-lg z-10">
                    <a href="{!! URL::route('events.export') !!}" class="flex items-center px-4 py-2 text-sm text-muted-foreground hover:bg-accent rounded-t-lg transition-colors" target="_blank" rel="noopener noreferrer">
                        <i class="bi bi-download mr-2"></i>
                        Export TXT
                    </a>
                    <a href="{!! URL::route('events.indexIcal') !!}" class="flex items-center px-4 py-2 text-sm text-muted-foreground hover:bg-accent rounded-b-lg transition-colors" target="_blank" rel="noopener noreferrer">
                        <i class="bi bi-calendar-event mr-2"></i>
                        Export iCal
                    </a>
                </div>
            </div>
    	</x-slot:actions>
    </x-page-header>

    <!-- Filters -->
    <x-filter-panel :action="route('calendar')" method="GET" :reset-url="route('calendar')" :has-filter="!empty($hasFilter)" :open="!empty($hasFilter)">
        <x-slot:badges>
            @if(!empty($filters['name']))
            <x-filter-badge>Name: {{ $filters['name'] }}</x-filter-badge>
            @endif
            @if(!empty($filters['venue']))
            <x-filter-badge>Venue: {{ $filters['venue'] }}</x-filter-badge>
            @endif
            @if(!empty($filters['tag']))
            <x-filter-badge>Tag: {{ collect((array) $filters['tag'])->filter()->map(fn ($tag) => $tagOptions[$tag] ?? $tag)->implode(', ') }}</x-filter-badge>
            @endif
            @if(!empty($filters['related']))
            <x-filter-badge>Related: {{ $filters['related'] }}</x-filter-badge>
            @endif
            @if(!empty($filters['event_type']))
            <x-filter-badge>Type: {{ $filters['event_type'] }}</x-filter-badge>
            @endif
            @include('events.filters.audience-badges')
            @if(!empty($filters['display_type']) && $filters['display_type'] !== 'all')
            <x-filter-badge>{{ \App\Filters\EventFilters::DISPLAY_TYPES[$filters['display_type']] ?? $filters['display_type'] }}</x-filter-badge>
            @endif
        </x-slot:badges>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4">
            <!-- Name Filter -->
            <div class="min-w-0">
                <label for="filter_name" class="block text-sm font-medium text-muted-foreground mb-1">Name</label>
                <x-ui.input type="text"
                    name="filters[name]"
                    id="filter_name"
                    value="{{ $filters['name'] ?? '' }}"
                    placeholder="Event name..." />
            </div>

            <!-- Tag Filter -->
            <div class="min-w-0">
                <label for="filter_tag" class="block text-sm font-medium text-muted-foreground mb-1">Tags</label>
                <x-ui.select-field name="filters[tag][]" load="tags/slug" :options="array_filter($tagOptions ?? [], fn($key) => $key !== '', ARRAY_FILTER_USE_KEY)" :selected="$filters['tag'] ?? null"
                    data-theme="tailwind" class="form-select-tw select2" data-placeholder="Select tags" id="filter_tag" multiple />
            </div>

            <!-- Venue Filter -->
            <div class="min-w-0">
                <label for="filter_venue" class="block text-sm font-medium text-muted-foreground mb-1">Venue</label>
                <x-ui.select-field name="filters[venue]" load="venues/name" :options="$venueOptions ?? ['' => '']" :selected="$filters['venue'] ?? null"
                    data-theme="tailwind" class="form-select-tw select2" data-placeholder="Select a venue" id="filter_venue" />
            </div>

            <!-- Related Entity Filter -->
            <div class="min-w-0">
                <label for="filter_related" class="block text-sm font-medium text-muted-foreground mb-1">Related artist or venue</label>
                <x-ui.select-field name="filters[related]" load="entities/name" :options="$relatedOptions ?? ['' => '']" :selected="$filters['related'] ?? null"
                    data-theme="tailwind" class="form-select-tw select2" data-placeholder="Select an artist or venue" id="filter_related" />
            </div>

            <!-- Event Type Filter -->
            <div class="min-w-0">
                <label for="filter_event_type" class="block text-sm font-medium text-muted-foreground mb-1">Event Type</label>
                <x-ui.select-field name="filters[event_type]" :options="$eventTypeOptions ?? ['' => '']" :selected="$filters['event_type'] ?? null"
                    data-theme="tailwind" class="form-select-tw select2" data-placeholder="Select a type" id="filter_event_type" />
            </div>

            @include('events.filters.audience-fields')

            @auth
            <!-- Display Type Filter -->
            <div class="min-w-0">
                <label for="filter_display_type" class="block text-sm font-medium text-muted-foreground mb-1">Display Type</label>
                <x-ui.select name="filters[display_type]" id="filter_display_type">
                    @foreach(\App\Filters\EventFilters::DISPLAY_TYPES as $value => $label)
                    <option value="{{ $value }}" {{ ($filters['display_type'] ?? 'all') === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            @endauth
        </div>

        <x-slot:actions>
            @if(isset($hasFilter) && $hasFilter)
            <button type="button" id="copy-filter-url-btn" class="px-4 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors flex items-center gap-2">
                <i class="bi bi-link-45deg"></i>
                <span>Copy Filter URL</span>
            </button>
            @endif
        </x-slot:actions>
    </x-filter-panel>

    @include('partials.calendar-tw', ['feedUrl' => $calendarFeedUrl, 'initialDate' => $initialDate])
</div>
@stop

@section('footer')
<script>
    // Actions menu toggle
    onPage(function (signal) {
        const btn = document.getElementById('actions-menu-btn');
        const dropdown = document.getElementById('actions-menu-dropdown');
        if (!btn || !dropdown) return;

        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const open = !dropdown.classList.contains('hidden');
            dropdown.classList.toggle('hidden', open);
            btn.setAttribute('aria-expanded', String(!open));
        });

        document.addEventListener('click', function() {
            dropdown.classList.add('hidden');
            btn.setAttribute('aria-expanded', 'false');
        }, { signal });
    });

    // Copy filter URL functionality
    document.getElementById('copy-filter-url-btn')?.addEventListener('click', function() {
        const filters = @json($filters ?? []);

        const params = new URLSearchParams();

        if (filters && Object.keys(filters).length > 0) {
            for (const [key, value] of Object.entries(filters)) {
                if (value !== null && value !== '' && value !== undefined) {
                    if (Array.isArray(value)) {
                        value.forEach(v => {
                            if (v !== null && v !== '') {
                                params.append(`filters[${key}][]`, v);
                            }
                        });
                    } else if (typeof value === 'object' && value !== null) {
                        for (const [subKey, subValue] of Object.entries(value)) {
                            if (subValue !== null && subValue !== '') {
                                params.append(`filters[${key}][${subKey}]`, subValue);
                            }
                        }
                    } else {
                        params.append(`filters[${key}]`, value);
                    }
                }
            }
        }

        const baseUrl = '{{ route('calendar') }}';
        const fullUrl = `${baseUrl}?${params.toString()}`;

        navigator.clipboard.writeText(fullUrl).then(function() {
            const btn = document.getElementById('copy-filter-url-btn');
            const originalContent = btn.innerHTML;
            btn.innerHTML = '<i class="bi bi-check2"></i><span>Copied!</span>';
            btn.classList.add('bg-success/10', 'border-success/50', 'text-success');

            setTimeout(function() {
                btn.innerHTML = originalContent;
                btn.classList.remove('bg-success/10', 'border-success/50', 'text-success');
            }, 2000);
        }).catch(function(err) {
            alert('Failed to copy URL. Please copy manually: ' + fullUrl);
            console.error('Could not copy text: ', err);
        });
    });
</script>
@endsection
