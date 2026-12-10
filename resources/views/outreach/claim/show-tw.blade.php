@extends('layouts.app-tw')

@section('title', 'Claim '.$entity->name)

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')

<div class="max-w-2xl mx-auto">
	@if ($state === 'guest')
	<x-page-header>
		<x-slot:title>Claim {{ $entity->name }} on Arcane City</x-slot:title>
		Run {{ $entity->name }}? You can ask to manage its page here.
	</x-page-header>

	<div class="card-tw">
		<div class="p-6 space-y-4">
			<p class="text-foreground">
				When you confirm, we send your request to the site admin. Once they approve it,
				you can edit the page's details, links, contacts and photos.
			</p>
			<p class="text-muted-foreground text-sm">
				You need an account to do this. Sign up or log in and you'll come straight back here.
			</p>
			<div class="flex flex-wrap items-center gap-3">
				<x-ui.button href="{{ route('register') }}" variant="default">Sign up</x-ui.button>
				<x-ui.button href="{{ route('login') }}" variant="outline">Log in</x-ui.button>
			</div>
		</div>
	</div>
	@elseif ($state === 'unverified')
	<x-page-header>
		<x-slot:title>Verify your email first</x-slot:title>
		Then you can ask to manage {{ $entity->name }}.
	</x-page-header>

	<div class="card-tw">
		<div class="p-6 space-y-4">
			<p class="text-foreground">
				We sent you an email with a link. Open it and you'll come back here to confirm your request.
			</p>
			<form action="{{ route('verification.resend') }}" method="POST">
				@csrf
				<x-ui.button type="submit" variant="outline">Send the email again</x-ui.button>
			</form>
		</div>
	</div>
	@else
	<x-page-header>
		<x-slot:title>Claim {{ $entity->name }} as {{ auth()->user()->name }}?</x-slot:title>
		We'll send your request to the site admin, and email you when it's approved.
	</x-page-header>

	<div class="card-tw">
		<div class="p-6">
			<form action="{{ route('outreach.claim.confirm', $token) }}" method="POST" class="flex flex-wrap items-center gap-4">
				@csrf
				<x-ui.button type="submit" variant="default">Request to manage this page</x-ui.button>
				<a href="{{ route('entities.show', $entity) }}" class="text-sm text-muted-foreground hover:text-foreground">Not now</a>
			</form>
		</div>
	</div>
	@endif
</div>

@stop
