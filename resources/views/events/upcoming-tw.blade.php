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

	@include('events.days-tw')
</section>
@stop
