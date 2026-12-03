@extends('layouts.app-tw')

@section('title', 'Wrapped')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: the state of each user's Wrapped for a year (#2507). --}}
<div class="mb-6">
    <h1 class="text-3xl font-bold text-primary mb-2">Wrapped</h1>
    <p class="text-muted-foreground">
        Everyone who marked a show in {{ $year }} as attending. A Wrapped is built the first time it is opened, by its owner or from here.
        Opening someone else's is recorded in the activity log.
    </p>
</div>

<div class="grid grid-cols-3 gap-4 mb-6">
    @foreach (['generated' => 'Generated', 'watched' => 'Watched', 'dismissed' => 'Dismissed'] as $key => $label)
        <div class="card-tw p-4">
            <div class="text-2xl font-bold text-foreground tabular-nums">{{ number_format($counts[$key]) }}</div>
            <div class="text-sm text-muted-foreground">{{ $label }}</div>
        </div>
    @endforeach
</div>

<div class="card-tw p-4 mb-6">
    <form method="GET" action="{{ route('wrapped.admin.index') }}" class="flex flex-wrap items-end gap-4">
        <div>
            <label for="wrapped-year" class="block text-sm text-muted-foreground mb-1">Year</label>
            <select id="wrapped-year" name="year" class="form-select-tw">
                @foreach ($years as $option)
                    <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex-1 min-w-48">
            <label for="wrapped-q" class="block text-sm text-muted-foreground mb-1">User</label>
            <input type="search" id="wrapped-q" name="q" value="{{ $search }}" placeholder="Name or email" class="form-input-tw">
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit">Show</x-ui.button>
            <a href="{{ route('wrapped.admin.index') }}" class="px-4 py-2 text-sm text-muted-foreground hover:text-foreground transition-colors">Reset</a>
        </div>
    </form>
</div>

<div class="card-tw p-4">
    @if ($users->isEmpty())
        <x-empty-state icon="bi-stars" compact>
            {{ $search !== '' ? 'No one matching that marked a show in '.$year.'.' : 'No one marked a show in '.$year.'.' }}
        </x-empty-state>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-muted-foreground border-b border-border">
                        <th class="py-2 pr-4">User</th>
                        <th class="py-2 pr-4 text-right" title="Shows marked as attending. The Wrapped counts only those the user can still see.">Marked</th>
                        <th class="py-2 pr-4">Summary</th>
                        <th class="py-2 pr-4">Generated</th>
                        <th class="py-2 pr-4">Watched</th>
                        <th class="py-2 pr-4">Dismissed</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $member)
                        @php
                            $row = $rows->get($member->id);
                            $summary = collect($row?->payload['cards'] ?? [])->firstWhere('type', 'summary');
                        @endphp
                        <tr class="border-b border-border/50 align-top">
                            <td class="py-2 pr-4">
                                <a href="{{ route('users.show', $member->id) }}" class="text-primary hover:underline">{{ $member->name }}</a>
                                <div class="text-xs text-muted-foreground">{{ $member->email }}</div>
                            </td>
                            <td class="py-2 pr-4 text-right tabular-nums">{{ number_format($member->shows_count) }}</td>
                            <td class="py-2 pr-4 text-muted-foreground">
                                @if ($summary)
                                    {{ collect($summary['stats'])->map(fn ($stat) => $stat[0].' '.$stat[1])->implode(' · ') }}
                                @else
                                    —
                                @endif
                            </td>
                            @foreach (['generated_at', 'viewed_at', 'dismissed_at'] as $stamp)
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $row?->{$stamp}?->format('M j, g:ia') ?? '—' }}</td>
                            @endforeach
                            <td class="py-2 text-right whitespace-nowrap">
                                <a href="{{ route('users.wrapped', ['user' => $member->id, 'year' => $year]) }}" class="text-primary hover:underline">View Wrapped</a>
                                <form method="POST" action="{{ route('wrapped.admin.regenerate', ['user' => $member->id, 'year' => $year]) }}" class="inline ml-3">
                                    @csrf
                                    <button type="submit" class="text-primary hover:underline">Regenerate</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{!! $users->onEachSide(2)->links('vendor.pagination.tailwind') !!}</div>
    @endif
</div>
@stop
