@extends('layouts.app-tw')

@section('title','Event Calendar - Tags')

@section('calendar.include')
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
@endsection

@section('content')
<div class="w-full">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-6">
        <h1 class="text-3xl font-bold text-foreground">Events Calendar - By Tag</h1>
    </div>

    @include('partials.calendar-tw', ['feedUrl' => '/api/tag-calendar-events', 'initialDate' => null, 'going' => false])
</div>
@stop
