@extends('layouts.app-tw')

@section('title'){{ config('app.tagline')}}@endsection

@section('page.json')
@include('pages.home-json-ld')
@endsection

@section('og-image'){{ url('/').'/images/arcane-city-promo.jpg' }}@endsection

@section('content')

{{-- Route::has() guards the route() call: if the compiled route cache is stale
     during a deploy (the wrapped.site route not yet registered), the banner is
     skipped rather than fataling the whole public home page for every visitor
     (EVENTREPO-ZX). Entity/series banners pass a pre-built URL and aren't affected. --}}
@if (!empty($siteWrappedYear) && Route::has('wrapped.site'))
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

	@include('events.days-tw')
</section>

@stop
