@extends('layouts.app-tw')

@section('title'){{ config('app.tagline')}}@endsection

{{-- dated variants are navigation state, not distinct pages --}}
@if (($date ?? '') !== '')
@section('canonical')
<link rel="canonical" href="{{ \App\Services\SeoMeta::canonicalFor('/events/upcoming') }}">
@endsection
@section('meta.robots')
<meta name="robots" content="noindex, follow">
@endsection
@endif

@section('content')

@include('partials.home-intro-tw')

<!-- Upcoming Events Section -->
<section id="upcoming-events" class="space-y-6">
	<h2 class="sr-only">Upcoming events</h2>

	{{-- the sidebar has these; shown where it is folded away into the menu button --}}
	<div class="lg:hidden flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
		@foreach (\App\Enums\EventTimeWindow::cases() as $window)
		<a href="{{ url($window->path()) }}" class="hover:text-primary transition-colors">{{ $window->label() }}</a>
		@if (!$loop->last)
		<span aria-hidden="true">&middot;</span>
		@endif
		@endforeach
	</div>

	@include('events.4days-tw')
</section>
@stop

@section('footer')
<script type="text/javascript">
// init app module on document load
$(function() {
	Home.init();
});
</script>
@stop
