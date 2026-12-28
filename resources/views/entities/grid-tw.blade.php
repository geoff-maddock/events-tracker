@if (isset($entities) && count($entities) > 0)
<div class="card-rows-tw grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-6" data-list-items="{{ $listState ?? '' }}">
	@foreach ($entities as $entity)
		@include('entities.card-tw', ['entity' => $entity])
	@endforeach
</div>
@else
@if (($type ?? '') === 'Following' && empty($hasFilter))
@include('partials.following-empty-tw', ['what' => 'artists or venues'])
@else
<x-empty-state icon="bi-building" compact>No artists or venues found.</x-empty-state>
@endif
@endif
