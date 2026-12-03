{{--
    "Watch your Arcane City Wrapped?" (#2507): offered once per year, on a
    signed-in page view between December 1 and January 7, to a user who marked
    shows that year and has neither watched the Wrapped nor dismissed this.

    Looks like the Wrapped itself: a few of the user's flyers behind night ink,
    the same lettering and colours. No sound here; that starts on the Wrapped's
    own start screen. Focus is trapped and returned by dialog-focus.js, which
    handles every role="dialog" on the site.

    $prompt  array{year, watch_url, dismiss_url, flyers} from UserWrappedService::promptFor()
--}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@900&family=Archivo:wght@500;800&display=swap" rel="stylesheet">
<div x-data="{
        open: true,
        dismiss() {
            if (!this.open) return;
            this.open = false;
            fetch(@js($prompt['dismiss_url']), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            }).then((response) => {
                if (!response.ok) throw new Error(response.status);
            }).catch(() => window.notify && window.notify({
                title: 'Not saved',
                message: 'We couldn\'t save that, so the Wrapped prompt may show again.',
                level: 'warning',
            }));
        },
     }"
     x-show="open" x-cloak
     @keydown.escape.window="dismiss()"
     class="fixed inset-0 bg-black/70 z-50 flex items-center justify-center p-4"
     role="dialog" aria-modal="true" aria-labelledby="wrapped-prompt-title" aria-describedby="wrapped-prompt-text"
     @click.self="dismiss()">
    <div class="relative w-full max-w-sm overflow-hidden rounded-2xl bg-[#0f0c14] text-[#f2ede1] shadow-2xl ring-1 ring-white/10" style="font-family: Archivo, system-ui, sans-serif">
        @if (!empty($prompt['flyers']))
            <div class="absolute -inset-6 grid grid-cols-4 gap-2 opacity-40 -rotate-6 scale-110" aria-hidden="true">
                @foreach (array_slice(array_merge($prompt['flyers'], $prompt['flyers'], $prompt['flyers']), 0, 16) as $flyer)
                    <img src="{{ $flyer }}" alt="" loading="lazy" class="w-full aspect-square object-cover" onerror="this.style.visibility='hidden'">
                @endforeach
            </div>
        @endif
        <div class="absolute inset-0 bg-gradient-to-b from-[#0f0c14]/30 via-[#0f0c14]/85 to-[#0f0c14]" aria-hidden="true"></div>

        <button type="button" @click="dismiss()" aria-label="Close: don't ask again this year"
                class="absolute top-2 right-2 z-10 inline-flex h-11 w-11 items-center justify-center rounded-full bg-[#0f0c14]/70 text-[#f2ede1] hover:bg-[#0f0c14] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#ffe14d]">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>

        <div class="relative px-6 pb-6 pt-28">
            <p class="text-sm font-extrabold text-[#ffe14d]">{{ Auth::user()->name }}, it's here</p>
            <h2 id="wrapped-prompt-title" class="mt-1 text-5xl uppercase leading-[0.9]" style="font-family: 'Big Shoulders Display', Impact, 'Arial Narrow', sans-serif; font-weight: 900">
                Watch your Arcane City <span class="text-[#ff3ea5]">Wrapped?</span>
            </h2>
            <p id="wrapped-prompt-text" class="mt-3 text-base font-medium text-[#f2ede1]/90">
                Your {{ $prompt['year'] }} in shows, venues and late nights, as a one-minute story.
            </p>
            <div class="mt-6 flex flex-wrap items-center gap-4">
                <a href="{{ $prompt['watch_url'] }}" autofocus
                   class="inline-flex items-center gap-2 rounded-full bg-[#ff3ea5] px-6 py-3 text-lg font-extrabold text-[#0f0c14] hover:bg-[#ffe14d] transition-colors focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-2 focus-visible:outline-[#ffe14d]">
                    <i class="bi bi-play-fill text-2xl" aria-hidden="true"></i>
                    Watch now
                </a>
                <button type="button" @click="dismiss()"
                        class="px-2 py-3 text-sm font-semibold underline underline-offset-4 text-[#f2ede1]/85 hover:text-[#f2ede1] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#ffe14d]">
                    Not now
                </button>
            </div>
        </div>
    </div>
</div>
