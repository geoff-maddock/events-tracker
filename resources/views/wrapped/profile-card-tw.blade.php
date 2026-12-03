{{--
    The Wrapped links on a profile (#2507): the newest year as a banner, the
    earlier ones as links. $wrappedYears is empty for anyone but the profile's
    owner and admins, so nothing shows for them.
--}}
@if (!empty($wrappedYears))
    @php $ownWrapped = Auth::id() === $user->id; @endphp
    <div class="mb-6 rounded-lg overflow-hidden border border-border bg-[#0f0c14] text-[#f2ede1]">
        <div class="flex flex-wrap items-center justify-between gap-4 p-5">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-wide text-[#ffe14d]">Arcane City Wrapped</p>
                <h2 class="text-2xl font-extrabold leading-tight">
                    {{ $ownWrapped ? 'Your' : $user->name."'s" }} {{ $wrappedYears[0] }} <span class="text-[#ff3ea5]">Wrapped</span>
                </h2>
                <p class="text-sm text-[#f2ede1]/80 mt-1">
                    {{ $ownWrapped ? 'Your year in shows, as a story. Only you can see it.' : 'Private to this user. Opening it is recorded in the activity log.' }}
                </p>
                @if (count($wrappedYears) > 1)
                    <p class="text-sm mt-2">
                        <span class="text-[#f2ede1]/70">Earlier years:</span>
                        @foreach (array_slice($wrappedYears, 1) as $pastYear)
                            <a href="{{ route('users.wrapped', ['user' => $user->id, 'year' => $pastYear]) }}" class="underline underline-offset-2 hover:text-[#ffe14d] ml-1">{{ $pastYear }}</a>
                        @endforeach
                    </p>
                @endif
            </div>
            <a href="{{ route('users.wrapped', ['user' => $user->id, 'year' => $wrappedYears[0]]) }}"
               class="inline-flex items-center gap-2 px-5 py-3 rounded-full bg-[#ff3ea5] text-[#0f0c14] font-extrabold hover:bg-[#ffe14d] transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#ffe14d]">
                <i class="bi bi-play-fill text-xl" aria-hidden="true"></i>
                Watch
            </a>
        </div>
    </div>
@endif
