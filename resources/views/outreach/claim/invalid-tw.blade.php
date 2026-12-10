@extends('layouts.app-tw')

@section('title', 'Link no longer valid')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')

<div class="max-w-2xl mx-auto">
	<x-page-header title="This link is no longer valid">
		It may have been used already, or it has expired.
	</x-page-header>

	@if ($entity)
	<div class="card-tw">
		<div class="p-6 space-y-4">
			<p class="text-foreground">
				You can still ask to manage {{ $entity->name }} with the normal claim form.
			</p>
			<x-ui.button href="{{ route('entities.claim.create', $entity) }}" variant="default">Open the claim form</x-ui.button>
		</div>
	</div>
	@endif
</div>

@stop
