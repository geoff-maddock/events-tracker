{{--
    The Wrapped banner on a tag, entity or series page (#2521), shown while
    that year's Wrapped is being offered.

    $wrappedUrl   where it plays
    $wrappedYear  the year
    $wrappedName  whose year it is
    $wrappedNote  a line under the heading; optional
--}}
<div data-wrapped-banner class="mb-6 rounded-lg overflow-hidden border border-border bg-[#0f0c14] text-[#f2ede1]">
    <div class="flex flex-wrap items-center justify-between gap-4 p-5">
        <div class="min-w-0">
            <p class="text-xs font-bold uppercase tracking-wide text-[#ffe14d]">Arcane City Wrapped</p>
            <h2 class="text-2xl font-extrabold leading-tight">
                {{ $wrappedName }}: {{ $wrappedYear }} <span class="text-[#ff3ea5]">Wrapped</span>
            </h2>
            <p class="text-sm text-[#f2ede1]/80 mt-1">{{ $wrappedNote ?? 'The year in shows, as a story you can save as a video.' }}</p>
        </div>
        <a href="{{ $wrappedUrl }}"
           class="inline-flex items-center gap-2 px-5 py-3 rounded-full bg-[#ff3ea5] text-[#0f0c14] font-extrabold hover:bg-[#ffe14d] transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#ffe14d]">
            <i class="bi bi-play-fill text-xl" aria-hidden="true"></i>
            Watch
        </a>
    </div>
</div>
