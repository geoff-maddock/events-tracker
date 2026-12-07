@extends('layouts.app-tw')

@section('title', 'Activity')

@section('select2.include')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" />
@endsection

@section('content')

<!-- Page Header -->
<div class="mb-6">
    <h1 class="text-3xl font-bold text-primary mb-2">Activity</h1>
    <p class="text-muted-foreground">Recent activity and changes across the site.</p>
</div>

<!-- Filters -->
<x-filter-panel :action="route($filterRoute ?? 'activities.filter')" :reset-url="route('activities.reset')" :has-filter="$hasFilter" :open="$hasFilter">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="min-w-0">
            <label for="filter_message" class="block text-sm font-medium text-muted-foreground mb-1">Message</label>
            <input type="text" name="filters[message]" id="filter_message" value="{{ $filters['message'] ?? '' }}" class="form-input-tw" placeholder="Filter by message">
        </div>

        <div class="min-w-0">
            <label for="filter_object_table" class="block text-sm font-medium text-muted-foreground mb-1">Table</label>
            <input type="text" name="filters[object_table]" id="filter_object_table" value="{{ $filters['object_table'] ?? '' }}" class="form-input-tw" placeholder="Filter by table">
        </div>

        <div class="min-w-0">
            <label for="filter_action" class="block text-sm font-medium text-muted-foreground mb-1">Action</label>
            <x-ui.select-field name="filters[action]" :options="$actionOptions" :selected="$filters['action'] ?? null"
                class="form-select-tw" data-placeholder="Select an action" id="filter_action" />
        </div>

        <div class="min-w-0">
            <label for="filter_user" class="block text-sm font-medium text-muted-foreground mb-1">User</label>
            <x-ui.select-field name="filters[user]" :options="$userOptions" :selected="$filters['user'] ?? null"
                class="form-select-tw select2" data-placeholder="Select a user" data-theme="tailwind" data-allow-clear="true" id="filter_user" />
        </div>
    </div>
</x-filter-panel>

<x-list-toolbar heading="Activity" :paginator="$activities ?? null" :limit="$limit ?? 10" :sort="$sort ?? 'activities.created_at'" :direction="$direction ?? 'desc'"
	:limit-options="$limitOptions" :sort-options="$sortOptions" />

<!-- Activity List -->
<div class="card-tw divide-y divide-border">
    @forelse ($activities as $activity)
    <div class="p-4 hover:bg-accent/50 transition-colors">
        <div class="flex items-start gap-3">
            <span class="text-xs font-mono text-muted-foreground bg-secondary px-2 py-1 rounded">
                #{{ $activity->id }}
            </span>
            <div class="flex-1 min-w-0">
                <a href="{{ strtolower($activity->getShowLink()) }}" class="text-foreground hover:text-primary font-medium">
                    {{ $activity->message }}
                </a>
                @if($activity->object_name)
                    <span class="text-sm text-muted-foreground ml-2">{{ $activity->object_name }}</span>
                @endif

                <div class="mt-1 text-sm text-muted-foreground">
                    by
                    <a href="{{ route('activities.filter', ['filters[user]' => $activity->userName]) }}" class="hover:text-foreground">
                        {{ $activity->userName }}
                    </a>
                    <a href="{{ url('users/'.$activity->user_id) }}" class="text-primary hover:underline ml-1" title="Show user profile">
                        <i class="bi bi-person-circle"></i>
                    </a>
                    @if(isset($activity->created_at))
                        <span class="ml-2">on {{ $activity->created_at->format('m/d/Y H:i') }}</span>
                    @endif
                    @if(isset($activity->ip_address))
                        <span class="ml-2 font-mono text-xs">[{{ $activity->ip_address }}]</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @empty
    <x-empty-state icon="bi-inbox" compact>No activity found.</x-empty-state>
    @endforelse
</div>

<x-list-toolbar :paginator="$activities ?? null" :limit="$limit ?? 10" :sort="$sort ?? 'activities.created_at'" :direction="$direction ?? 'desc'"
	:limit-options="$limitOptions" :sort-options="$sortOptions" />

@stop

