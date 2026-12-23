{{--
    Turns on the audio player (#2607): resources/assets/js/player reads its settings
    from here. $mode is 'dock' for the bar at the bottom of a page or 'window' for
    /player; $query is a list for the window to open with.
--}}
@if (config('player.bar') && Route::has('player.queue'))
	<meta name="player" content="{{ json_encode([
		'mode' => $mode,
		'query' => $query ?? '',
		'user' => auth()->id(),
		'queueUrl' => route('player.queue'),
		'windowUrl' => route('player.show'),
		'loginUrl' => route('login'),
		'followUrl' => url('entities/__ID__/follow'),
		'unfollowUrl' => url('entities/__ID__/unfollow'),
	]) }}">
@endif
