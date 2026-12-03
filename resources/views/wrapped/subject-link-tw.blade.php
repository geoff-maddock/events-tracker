{{--
    The Wrapped banner on a tag, entity or series page (#2521), shown while
    that year's Wrapped is being offered. Its × closes every such banner for
    that year in this browser (a cookie the pages check); next year's show again.

    $wrappedUrl   where it plays
    $wrappedYear  the year
    $wrappedName  whose year it is
    $wrappedNote  a line under the heading; optional
--}}
@unless (app(\App\Services\UserWrappedService::class)->bannersClosed((int) $wrappedYear))
<div data-wrapped-banner
     x-data="{ closed: false, close() { document.cookie = @js(\App\Services\UserWrappedService::CLOSED_COOKIE.'='.$wrappedYear.'; path=/; max-age=5184000; samesite=lax'); this.closed = true; } }"
     x-show="!closed"
     class="relative mb-6 rounded-lg overflow-hidden border border-border bg-[#0f0c14] text-[#f2ede1]">
    <button type="button" @click="close()" aria-label="Close: don't show Wrapped banners again this year"
            title="Don't show again this year"
            class="absolute top-1 right-1 inline-flex h-11 w-11 items-center justify-center rounded-full text-[#f2ede1]/80 hover:text-[#f2ede1] hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#ffe14d]">
        <i class="bi bi-x-lg" aria-hidden="true"></i>
    </button>
    <div class="flex flex-wrap items-center justify-between gap-4 p-5 pr-14">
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
@endunless
