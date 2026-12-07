@props([
    'entity',
    'context' => null,
    'variant' => 'primary',
    // the whole chip is one link to the entity, with no second icon link (cards, #2512)
    'plain' => false,
])

@php
    // Determine the contextual filter route based on context
    $contextRoute = match($context) {
        'events' => route('events.relatedto', $entity->slug),
        'series' => url('/series/related-to/' . $entity->slug),
        'threads' => url('/threads/related-to/' . $entity->slug),
        'photos' => route('entities.show', $entity->slug), // No specific route for photos by entity
        'blogs' => route('entities.show', $entity->slug), // No specific route for blogs by entity
        default => route('entities.show', $entity->slug)
    };
    
    // Determine badge variant classes
    $variantClass = match($variant) {
        'primary' => 'badge-primary-tw',
        'accent' => 'badge-accent-tw',
        'secondary' => 'badge-secondary-tw',
        default => 'badge-primary-tw'
    };
@endphp

@if ($plain)
<a href="{{ route('entities.show', $entity->slug) }}" {{ $attributes->class(['badge-tw text-xs hover:underline', $variantClass]) }}>{{ $entity->name }}</a>
@else
<span class="badge-tw {{ $variantClass }} text-xs inline-flex items-center gap-1 group">
    <a href="{{ route('entities.show', $entity->slug) }}" 
       class="hover:underline" 
       title="View {{ $entity->name }}">
        {{ $entity->name }}
    </a>
    @if ($context)
    <a href="{{ $contextRoute }}"
       class="p-1 -mr-1 opacity-60 hover:opacity-100 transition-opacity"
       title="Filter {{ $context }} by {{ $entity->name }}"
       aria-label="Filter {{ $context }} by {{ $entity->name }}">
        <i class="bi bi-funnel text-xs" aria-hidden="true"></i>
    </a>
    @else
    <i class="bi bi-box-arrow-up-right text-xs opacity-60"></i>
    @endif
</span>
@endif
