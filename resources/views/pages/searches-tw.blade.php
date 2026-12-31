@extends('layouts.app-tw')

@section('title', 'Searches')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')
{{-- Admin: what people search for and don't find (#2624). --}}
<x-page-header title="Searches">
	What people looked for on the search page, most visitors first. Capitals and spaces don't matter, and words still being typed in the search box are left out.
</x-page-header>

<nav aria-label="Period" class="flex flex-wrap gap-2 mb-6">
	@foreach ($periods as $period)
	<x-ui.button :variant="$period === $days ? 'primary' : 'outline'" :href="route('searches.index', ['days' => $period])" :aria-current="$period === $days ? 'page' : null">{{ $period }} days</x-ui.button>
	@endforeach
</nav>

<p class="text-sm text-muted-foreground mb-6">
	{{ number_format($totals['searches']) }} {{ Str::plural('search', $totals['searches']) }} in the last {{ $days }} days, {{ number_format($totals['nothing']) }} of which found nothing.
	{{ number_format($totals['bots']) }} by known crawlers {{ $totals['bots'] === 1 ? 'is' : 'are' }} not counted. Crawlers that pose as a browser can't be told apart, so a search by a single visitor means little.
</p>

<div class="grid gap-6 xl:grid-cols-2 items-start">
	@foreach ($lists as $title => $searches)
	<section>
		<h2 class="text-xl font-semibold text-foreground mb-3">{{ $title }}</h2>
		<x-list-table :columns="['Search', 'Visitors', 'Searches', 'Last']" :empty="$searches->isEmpty()" empty-text="No searches in this period.">
			@foreach ($searches as $row)
			<tr>
				<x-list-table.cell label="Search" primary>{{ $row->words }}</x-list-table.cell>
				<x-list-table.cell label="Visitors" class="tabular-nums">{{ number_format($row->visitors) }}</x-list-table.cell>
				<x-list-table.cell label="Searches" class="tabular-nums" muted>{{ number_format($row->searches) }}</x-list-table.cell>
				<x-list-table.cell label="Last" class="whitespace-nowrap" muted>{{ $row->last_at->format('M j, Y') }}</x-list-table.cell>
			</tr>
			@endforeach
		</x-list-table>
	</section>
	@endforeach
</div>
@endsection
