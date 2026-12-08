@extends('layouts.app-tw')

@section('title', $menu->name)

@section('content')
<div class="max-w-4xl mx-auto">
    <x-page-header>
    	<x-slot:title>{{ $menu->name }}</x-slot:title>
    	<x-slot:actions>
            <x-ui.button variant="secondary" href="{{ route('menus.index') }}">
                <i class="bi bi-arrow-left mr-2"></i>All Menus
            </x-ui.button>
    	</x-slot:actions>
    </x-page-header>

    <div class="space-y-6">
        @forelse ($menu->blogs as $blog)
            <div class="card-tw p-6">
                @if ($blog->contentType?->name === "HTML" && $blog->user?->can('trust_blog'))
                    <div class="prose dark:prose-invert max-w-none">
                        {!! $blog->body !!}
                    </div>
                @else
                    <p class="text-foreground">{{ $blog->body }}</p>
                @endif
                <div class="mt-4 pt-4 border-t border-border">
                    <small class="text-muted-foreground">
                        <i class="bi bi-calendar mr-1"></i>{{ $blog->created_at->format('l F jS Y') }}
                    </small>
                </div>
            </div>
        @empty
            <x-empty-state icon="bi-file-text" boxed compact>No blog posts.</x-empty-state>
        @endforelse
    </div>

    @include('partials.social-footer-tw')
</div>
@stop
