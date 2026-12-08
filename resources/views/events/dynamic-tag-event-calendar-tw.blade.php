@extends('layouts.app-tw')

@section('title','Event Calendar - Tags')

@section('calendar.include')
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
@endsection

@section('content')
<div class="w-full">
    <x-page-header title="Events Calendar - By Tag" />

    @include('partials.calendar-tw', ['feedUrl' => '/api/tag-calendar-events', 'initialDate' => null, 'going' => false])
</div>
@stop
