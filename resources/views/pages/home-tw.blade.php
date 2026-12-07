@extends('layouts.app-tw')

@section('title'){{ config('app.tagline')}}@endsection

@section('page.json')
@include('pages.home-json-ld')
@endsection

@section('og-image'){{ url('/').'/images/arcane-city-promo.jpg' }}@endsection

@section('content')

@if (!empty($siteWrappedYear))
	@include('wrapped.subject-link-tw', [
		'wrappedUrl' => route('wrapped.site', ['year' => $siteWrappedYear]),
		'wrappedYear' => $siteWrappedYear,
		'wrappedName' => config('app.app_name'),
		'wrappedNote' => 'The whole scene\'s year in shows, as a story you can save as a video.',
	])
@endif

@include('partials.home-intro-tw')

<!-- Upcoming Events Section -->
<section id="upcoming-events" class="space-y-6">
	<h2 class="sr-only">Upcoming events</h2>

	@include('events.4days-tw')
</section>

@stop

@section('scripts.footer')
<script type="text/javascript">
// init app module on document load
$(function() {
	Home.init();
});
</script>
@stop
