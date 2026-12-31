@extends('layouts.app-tw')

@section('title', 'User Profile View')

@section('meta.robots')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('content')

<div class="max-w-7xl mx-auto">
    <!-- Header -->
    <x-page-header title="User Profile">
    	<x-slot:crumbs><span class="text-muted-foreground">@include('users.crumbs')</span></x-slot:crumbs>
    </x-page-header>

    <!-- Action Buttons -->
    <div class="flex items-center justify-between flex-wrap gap-2 mb-6">
        <!-- Primary actions (left) -->
        <div class="flex flex-wrap gap-2">
            @if ($canViewFullProfile)
                <a href="{{ route('users.attending', ['id' => $user->id]) }}" class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
                    <i class="bi bi-calendar-check mr-2"></i>
                    Attending
                </a>

            @endif
        </div>

        <!-- Secondary actions (right, three-dots menu). ml-auto keeps them on the right
             if the bar wraps on a phone; justify-between alone put them at the left (#2157) -->
        <div class="flex items-center gap-2 ml-auto">
            <a href="{{ URL::route('users.index') }}" class="inline-flex items-center px-3 py-2 bg-muted text-muted-foreground rounded-lg hover:bg-muted/80 transition-colors text-sm">
                <i class="bi bi-arrow-left mr-1"></i>
                Back
            </a>

            @php $canManageUser = $signedIn && (Auth::user()->id == $user->id || Auth::user()->id == Config::get('app.superuser')); @endphp
            @if ($canViewFullProfile || $canManageUser)
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" type="button" class="inline-flex items-center justify-center w-10 h-10 bg-muted text-muted-foreground rounded-lg hover:bg-muted/80 transition-colors" title="More actions">
                        <i class="bi bi-three-dots-vertical"></i>
                    </button>
                    <div x-show="open" @click.away="open = false" x-cloak
                         class="absolute right-0 mt-2 w-56 bg-card border border-border rounded-lg shadow-lg z-20 py-1">

                        @if ($canViewFullProfile)
                            <a href="{{ route('users.attendingIcal', ['id' => $user->id]) }}" class="flex items-center px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors">
                                <i class="bi bi-calendar-plus mr-3 w-4 text-center"></i>
                                Attending iCal
                            </a>
                            <a href="{{ route('users.interestedIcal', ['id' => $user->id]) }}" class="flex items-center px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors">
                                <i class="bi bi-calendar-heart mr-3 w-4 text-center"></i>
                                Interested iCal
                            </a>
                        @endif

                        @if ($canManageUser)
                        @if ($canViewFullProfile)
                            <div class="border-t border-border my-1"></div>
                        @endif

                        <a href="{{ route('users.edit', ['user' => $user->id]) }}" class="flex items-center px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors">
                            <i class="bi bi-pencil mr-3 w-4 text-center"></i>
                            Edit Profile
                        </a>

                        <form action="{{ route('users.restartOnboarding', ['id' => $user->id]) }}" method="POST">
                            @csrf
                            <button type="submit" class="w-full flex items-center px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors">
                                <i class="bi bi-arrow-clockwise mr-3 w-4 text-center"></i>
                                Restart Onboarding
                            </button>
                        </form>

                        <div class="border-t border-border my-1"></div>

                        <form action="{{ route('users.exportData', ['id' => $user->id]) }}" method="POST">
                            @csrf
                            <button type="submit"
                                class="w-full flex items-center px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors"
                                data-confirm="This will generate a ZIP file with all your data and email you a download link." data-confirm-button="Continue">
                                <i class="bi bi-download mr-3 w-4 text-center"></i>
                                Export My Data
                            </button>
                        </form>

                        @can('grant_access')
                            @if (!$user->isActive)
                                <a data-confirm="" data-confirm-button="Confirm" data-method="post" href="{{ route('users.activate', ['id' => $user->id]) }}" class="flex items-center px-4 py-2 text-sm text-success hover:bg-accent transition-colors">
                                    <i class="bi bi-check-circle mr-3 w-4 text-center"></i>
                                    Activate
                                </a>
                            @endif
                            @if ($user->isActive)
                                <a data-confirm="" data-confirm-button="Confirm" data-method="post" href="{{ route('users.reminder', ['id' => $user->id]) }}" class="flex items-center px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors">
                                    <i class="bi bi-bell mr-3 w-4 text-center"></i>
                                    Send Reminder
                                </a>
                            @endif
                        @endcan

                        @if ($user->isActive)
                            <a data-confirm="" data-confirm-button="Confirm" data-method="post" href="{{ route('users.weekly', ['id' => $user->id]) }}" class="flex items-center px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors">
                                <i class="bi bi-envelope mr-3 w-4 text-center"></i>
                                Send Weekly Update
                            </a>
                        @endif

                        <div class="border-t border-border my-1"></div>

                        <a href="{{ url('/password/reset') }}" class="flex items-center px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors">
                            <i class="bi bi-key mr-3 w-4 text-center"></i>
                            Set or Reset Password
                        </a>

                        @can('grant_access')
                            <a href="{!! route('users.showResetPassword', ['id' => $user->id]) !!}" class="flex items-center px-4 py-2 text-sm text-foreground hover:bg-accent transition-colors">
                                <i class="bi bi-key mr-3 w-4 text-center"></i>
                                Reset User Password
                            </a>
                        @endcan

                        @can('impersonate_user')
                            <div class="border-t border-border my-1"></div>
                            <a data-confirm="" data-confirm-button="Confirm" data-method="post" href="{{ route('user.impersonate', ['user' => $user->id]) }}" class="flex items-center px-4 py-2 text-sm text-warning hover:bg-accent transition-colors">
                                <i class="bi bi-person-badge mr-3 w-4 text-center"></i>
                                Impersonate
                            </a>
                        @endcan
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-6 mb-6">
        <!-- Profile Card -->
        <div class="card-tw xl:col-span-2">
            <div class="p-6">
                @php $primaryPhoto = $user->getPrimaryPhoto(); @endphp
                <div class="flex flex-col sm:flex-row gap-6">
                    @if ($primaryPhoto)
                        @php $primaryPhotoUrl = Storage::disk('external')->url($primaryPhoto->getStoragePath()); @endphp
                        <div class="flex-shrink-0">
                            {{-- phones stack the card, so the photo gets a bigger centred square there (#2158) --}}
                            <a href="{{ $primaryPhotoUrl }}" data-lightbox="user-photos" class="block w-64 h-64 max-w-full mx-auto sm:mx-0 sm:w-48 sm:h-48 overflow-hidden rounded-lg border border-border bg-card shadow">
                                <img src="{{ $primaryPhotoUrl }}" alt="{{ $user->name }}" class="w-full h-full object-cover hover:opacity-90 transition-opacity">
                            </a>
                        </div>
                    @endif
                    <div class="space-y-3 flex-1 min-w-0">
                    <div class="flex items-center gap-2">
                        <span class="font-semibold text-foreground">Name:</span>
                        <span class="text-foreground">{{ $user->full_name }}</span>
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="font-semibold text-foreground">Status:</span>
                        @if ($user->status->name !== 'Active')
                            <span class="text-warning font-medium">{{ $user->status->name }}</span>
                        @else
                            <span class="text-success">{{ $user->status->name }}</span>
                        @endif
                    </div>

                    @if ($user->profile->alias)
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-foreground">Alias:</span>
                            <span class="text-foreground">{{ $user->profile->alias }}</span>
                        </div>
                    @endif

                    @if (($signedIn && (Auth::user()->id == $user->id || Auth::user()->id == Config::get('app.superuser')) || $user->profile->setting_public_profile == 1))
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-foreground">Email:</span>
                            <a href="mailto:{{ $user->email }}" class="text-primary hover:underline">{{ $user->email }}</a>
                        </div>
                    @endif

                    @if ($canViewFullProfile)
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-foreground">Default Theme:</span>
                            <span class="text-foreground">{{ $user->profile->default_theme ?: Config::get('app.default_theme') }}</span>
                        </div>
                    @endif

                    @if ($canViewFullProfile && $showProfileContent && $user->profile->bio)
                        <div class="pt-4 border-t border-border">
                            <span class="font-semibold text-foreground block mb-2">Bio:</span>
                            <p class="text-muted-foreground">{{ $user->profile->bio }}</p>
                            @if (Auth::id() === $user->id && !$user->isTrusted())
                                <p class="text-xs text-muted-foreground mt-2">
                                    <i class="bi bi-eye-slash mr-1"></i>Only you can see your bio and social links until your account is established.
                                </p>
                            @endif
                        </div>
                    @endif

                    <!-- Social Links -->
                    @if ($canViewFullProfile && $showProfileContent && ($user->profile->facebook_username || $user->profile->twitter_username || $user->profile->instagram_username))
                        <div class="pt-4 border-t border-border">
                            <span class="font-semibold text-foreground block mb-2">Social:</span>
                            <div class="flex flex-wrap gap-3">
                                @if ($user->profile->facebook_username)
                                    <a href="https://facebook.com/{{ $user->profile->facebook_username }}" target="_blank" class="inline-flex items-center gap-1 text-primary hover:underline">
                                        <i class="bi bi-facebook"></i>
                                        {{ $user->profile->facebook_username }}
                                    </a>
                                @endif
                                @if ($user->profile->twitter_username)
                                    <a href="https://twitter.com/{{ $user->profile->twitter_username }}" target="_blank" class="inline-flex items-center gap-1 text-primary hover:underline">
                                        <i class="bi bi-twitter-x"></i>
                                        {{ '@' }}{{ $user->profile->twitter_username }}
                                    </a>
                                @endif
                                @if ($user->profile->instagram_username)
                                    <a href="https://instagram.com/{{ $user->profile->instagram_username }}" target="_blank" class="inline-flex items-center gap-1 text-primary hover:underline">
                                        <i class="bi bi-instagram"></i>
                                        {{ '@' }}{{ $user->profile->instagram_username }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endif

                    <!-- Settings -->
                    <div class="pt-4 border-t border-border">
                        <span class="font-semibold text-foreground block mb-2">Settings:</span>
                        <div class="space-y-1 text-sm">
                            @if (($signedIn && (Auth::user()->id == $user->id || Auth::user()->id == Config::get('app.superuser')) || $user->profile->setting_public_profile == 1))
                                <div class="flex items-center gap-2">
                                    <i class="bi {{ $user->profile->setting_weekly_update ? 'bi-check-circle text-success' : 'bi-x-circle text-muted-foreground' }}"></i>
                                    <span class="text-muted-foreground">Receive Weekly Updates</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="bi {{ $user->profile->setting_daily_update ? 'bi-check-circle text-success' : 'bi-x-circle text-muted-foreground' }}"></i>
                                    <span class="text-muted-foreground">Receive Daily Updates</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="bi {{ $user->profile->setting_instant_update ? 'bi-check-circle text-success' : 'bi-x-circle text-muted-foreground' }}"></i>
                                    <span class="text-muted-foreground">Receive Instant Updates</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="bi {{ $user->profile->setting_forum_update ? 'bi-check-circle text-success' : 'bi-x-circle text-muted-foreground' }}"></i>
                                    <span class="text-muted-foreground">Receive Forum Updates</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="bi {{ $user->profile->setting_attending_update ? 'bi-check-circle text-success' : 'bi-x-circle text-muted-foreground' }}"></i>
                                    <span class="text-muted-foreground">Receive Changes to Events I'm Attending</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="bi {{ $user->profile->setting_notify_threads_by_follow ? 'bi-check-circle text-success' : 'bi-x-circle text-muted-foreground' }}"></i>
                                    <span class="text-muted-foreground">Notify Discussions by Follow</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="bi {{ $user->profile->setting_feedback_requests ? 'bi-check-circle text-success' : 'bi-x-circle text-muted-foreground' }}"></i>
                                    <span class="text-muted-foreground">Receive Feedback Requests</span>
                                </div>
                            @endif
                            <div class="flex items-center gap-2">
                                <i class="bi {{ $user->profile->setting_public_profile ? 'bi-check-circle text-success' : 'bi-x-circle text-muted-foreground' }}"></i>
                                <span class="text-muted-foreground">Public Profile</span>
                            </div>
                        </div>
                    </div>

                    <!-- Private Profile Notice -->
                    @if (!$canViewFullProfile)
                        <div class="pt-4 border-t border-border">
                            <div class="bg-muted/50 border border-border rounded-lg p-4 text-center">
                                <i class="bi bi-lock text-3xl text-muted-foreground mb-2 block"></i>
                                <p class="text-muted-foreground">This user has a private profile.</p>
                            </div>
                        </div>
                    @endif

                    <!-- Groups: only admins and the user themselves see memberships (#2233) -->
                    @if (Auth::id() === $user->id || Auth::user()?->can('admin'))
                        @unless ($user->groups->isEmpty())
                        <div class="pt-4 border-t border-border">
                            <span class="font-semibold text-foreground block mb-2">Groups:</span>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($user->groups as $group)
                                    @can('admin')
                                    <a href="/groups/{{ $group->id }}" title="{{ $group->description }}" class="badge-tw badge-primary-tw">
                                        {{ $group->label }}
                                    </a>
                                    @else
                                    <span title="{{ $group->description }}" class="badge-tw badge-primary-tw">
                                        {{ $group->label }}
                                    </span>
                                    @endcan
                                @endforeach
                            </div>
                        </div>
                        @endunless
                    @endif

                    <!-- Activity Info -->
                    @if ($canViewFullProfile)
                    <div class="pt-4 border-t border-border text-sm text-muted-foreground">
                        <div class="flex flex-wrap gap-4">
                            <span><strong>Joined:</strong> {{ $user->created_at->format('M j, Y') }}</span>
                            <span><strong>Logins:</strong> {{ $user->loginCount }}</span>
                            <span><strong>Last Active:</strong> {{ $user->lastActivity ? $user->lastActivity->created_at->format('M j, Y') : 'Never' }}</span>
                        </div>
                    </div>
                    @endif

                    <!-- Delete Button -->
                    @if ($signedIn && (Auth::user()->id == $user->id || Auth::user()->id == Config::get('app.superuser')))
                        <div class="pt-4 border-t border-border">
                            <div class="card-tw border-destructive/20">
                                <div class="p-6">
                                    <h2 class="text-lg font-semibold text-destructive mb-2">Danger Zone</h2>
                                    <p class="text-sm text-muted-foreground mb-4">Once you delete a user, there is no going back. Please be certain.</p>

                                    <form action="{{ route('users.destroy', $user->id) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete this user? This action cannot be undone.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center px-4 py-2 bg-destructive text-destructive-foreground rounded-lg hover:bg-destructive/90 transition-colors">
                                            <i class="bi bi-trash mr-2"></i>
                                            Delete User
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- Photos Card -->
        <div class="card-tw xl:col-span-1">
            <div class="p-6">
                <h3 class="text-lg font-semibold text-foreground mb-4">Photos</h3>

                @if ($canViewFullProfile && Auth::check() && (Auth::id() === $user->id || Auth::user()->can('grant_access')))
                    <div class="mb-4 rounded-lg border-2 border-dashed border-gray-300 dark:border-gray-700 hover:border-gray-400 dark:hover:border-gray-600 transition-colors p-2">
                        <form action="/users/{{ $user->id }}/photos" class="dropzone !border-0 !rounded-lg text-center cursor-pointer" id="myDropzone" method="POST">
                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                        </form>
                    </div>
                @endif

                @if ($user->photos->count() > 0)
                    <div class="grid grid-cols-3 sm:grid-cols-4 gap-3">
                        @foreach ($user->photos as $photo)
                            <div class="relative group">
                                <a href="{{ Storage::disk('external')->url($photo->getStoragePath()) }}" data-lightbox="user-photos" class="block aspect-square overflow-hidden rounded-lg">
                                    <img src="{{ Storage::disk('external')->url($photo->getStorageThumbnail()) }}" alt="{{ $user->name }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                                </a>
                                @can('update', $photo)
                                    <div class="absolute bottom-1 right-1 flex gap-1">
                                        @if ($photo->is_primary)
                                            <form action="/photos/{{ $photo->id }}/unset-primary" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" title="Primary Photo [Click to unset]" class="p-1 bg-primary text-primary-foreground rounded text-xs">
                                                    <i class="bi bi-star-fill"></i>
                                                </button>
                                            </form>
                                        @else
                                            <form action="/photos/{{ $photo->id }}/set-primary" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" title="Set as primary photo" class="p-1 bg-muted text-muted-foreground rounded text-xs hover:bg-accent">
                                                    <i class="bi bi-star"></i>
                                                </button>
                                            </form>
                                        @endif
                                        <form action="{{ route('photos.destroy', $photo->id) }}" method="POST" class="inline" data-confirm="Delete this photo?" data-confirm-button="Yes, delete it">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="Delete photo" class="p-1 bg-destructive text-destructive-foreground rounded text-xs">
                                                <i class="bi bi-trash-fill"></i>
                                            </button>
                                        </form>
                                    </div>
                                @endcan
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-muted-foreground text-center py-4">No photos uploaded yet.</p>
                @endif
            </div>
        </div>
    </div>

    {{-- the Wrapped banner sits below the main profile, above the lists (#2507) --}}
    @include('wrapped.profile-card-tw')

    <!-- Events and Following Cards -->
    @if ($canViewFullProfile)
        <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-2 gap-6">
            <!-- Events Card -->
            <div class="card-tw xl:col-span-1">
            @if (isset($tabs) && isset($tabs['events']))
                <div class="border-b border-border px-6 py-4">
                    <h3 class="text-lg font-semibold text-foreground">Events</h3>
                </div>
                <div class="px-6 py-3 border-b border-border bg-muted/30">
                    <div class="flex gap-2">
                        <a href="/users/{{ $user->id }}?tabs[events]=created&tabs[following]={{ $tabs['following'] }}"
                           class="px-4 py-2 rounded-lg text-sm font-medium transition-colors {{ $tabs['events'] === 'created' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent' }}">
                            Created
                            @if ($tabs['events'] === 'created')
                                <span class="ml-1 px-2 py-0.5 bg-amber-500 text-black text-xs rounded-full font-semibold">{{ $user->eventCount }}</span>
                            @endif
                        </a>
                        <a href="/users/{{ $user->id }}?tabs[events]=attending&tabs[following]={{ $tabs['following'] }}"
                           class="px-4 py-2 rounded-lg text-sm font-medium transition-colors {{ $tabs['events'] === 'attending' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent' }}">
                            Attending
                            @if ($tabs['events'] === 'attending')
                                <span class="ml-1 px-2 py-0.5 bg-amber-500 text-black text-xs rounded-full font-semibold">{{ $user->attendingCount }}</span>
                            @endif
                        </a>
                    </div>
                </div>
                <div class="p-6">
                    @if ($tabs['events'] === 'created')
                        @include('events.list-tw', ['events' => $profileEvents])
                        <div class="mt-4 pt-4 border-t border-border">
                            <a href="{{ route('events.index') }}" class="text-primary hover:underline text-sm">
                                View all events &rarr;
                            </a>
                        </div>
                    @else
                        @include('events.list-tw', ['events' => $profileEvents])
                        <div class="mt-4 pt-4 border-t border-border">
                            <a href="{{ route('users.attending', ['id' => $user->id, 'filters[start_at][start]' => '']) }}" class="text-primary hover:underline text-sm">
                                View all events attending &rarr;
                            </a>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <!-- Following Card -->
        <div class="card-tw xl:col-span-1">
            @if (isset($tabs) && isset($tabs['following']))
                <div class="border-b border-border px-6 py-4">
                    <h3 class="text-lg font-semibold text-foreground">Following</h3>
                </div>
                <div class="px-6 py-3 border-b border-border bg-muted/30">
                    <div class="flex flex-wrap gap-2">
                        <a href="/users/{{ $user->id }}?tabs[events]={{ $tabs['events'] }}&tabs[following]=tags"
                           class="px-4 py-2 rounded-lg text-sm font-medium transition-colors {{ $tabs['following'] === 'tags' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent' }}">
                            Tags
                            @if ($tabs['following'] === 'tags')
                                <span class="ml-1 px-2 py-0.5 bg-amber-500 text-black text-xs rounded-full font-semibold">{{ $user->countTagsFollowing() }}</span>
                            @endif
                        </a>
                        <a href="/users/{{ $user->id }}?tabs[events]={{ $tabs['events'] }}&tabs[following]=entities"
                           class="px-4 py-2 rounded-lg text-sm font-medium transition-colors {{ $tabs['following'] === 'entities' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent' }}">
                            Artists &amp; Venues
                            @if ($tabs['following'] === 'entities')
                                <span class="ml-1 px-2 py-0.5 bg-amber-500 text-black text-xs rounded-full font-semibold">{{ $user->countEntitiesFollowing() }}</span>
                            @endif
                        </a>
                        <a href="/users/{{ $user->id }}?tabs[events]={{ $tabs['events'] }}&tabs[following]=series"
                           class="px-4 py-2 rounded-lg text-sm font-medium transition-colors {{ $tabs['following'] === 'series' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent' }}">
                            Series
                            @if ($tabs['following'] === 'series')
                                <span class="ml-1 px-2 py-0.5 bg-amber-500 text-black text-xs rounded-full font-semibold">{{ $user->countSeriesFollowing() }}</span>
                            @endif
                        </a>
                        <a href="/users/{{ $user->id }}?tabs[events]={{ $tabs['events'] }}&tabs[following]=threads"
                           class="px-4 py-2 rounded-lg text-sm font-medium transition-colors {{ $tabs['following'] === 'threads' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent' }}">
                            Threads
                            @if ($tabs['following'] === 'threads')
                                <span class="ml-1 px-2 py-0.5 bg-amber-500 text-black text-xs rounded-full font-semibold">{{ $user->countThreadsFollowing() }}</span>
                            @endif
                        </a>
                    </div>
                </div>
                <div class="p-6">
                    @switch($tabs['following'])
                        @case('tags')
                            @php $followed = $user->getTagsFollowing(); @endphp
                            @if (count($followed) === 0 && Auth::id() === $user->id)
                                @include('partials.following-empty-tw', ['what' => 'tags'])
                            @else
                                @include('tags.list-tw', ['tags' => $followed])
                            @endif
                            @break
                        @case('entities')
                            @php $followed = $user->getEntitiesFollowing()->take(20); @endphp
                            @if (count($followed) === 0 && Auth::id() === $user->id)
                                @include('partials.following-empty-tw', ['what' => 'artists or venues'])
                            @else
                                @include('entities.list-tw', ['entities' => $followed])
                            @endif
                            <div class="mt-4 pt-4 border-t border-border">
                                <a href="{{ route('entities.following') }}" class="text-primary hover:underline text-sm">
                                    View all followed &rarr;
                                </a>
                            </div>
                            @break
                        @case('series')
                            @php $followed = $user->getSeriesFollowing()->take(20); @endphp
                            @if (count($followed) === 0 && Auth::id() === $user->id)
                                @include('partials.following-empty-tw', ['what' => 'series'])
                            @else
                                @include('series.list-tw', ['series' => $followed])
                            @endif
                            <div class="mt-4 pt-4 border-t border-border">
                                <a href="{{ route('series.following') }}" class="text-primary hover:underline text-sm">
                                    View all series followed &rarr;
                                </a>
                            </div>
                            @break
                        @case('threads')
                            @include('threads.list-tw', ['threads' => $user->getThreadsFollowing(Auth::user())->take(20)])
                            <div class="mt-4 pt-4 border-t border-border">
                                <a href="{{ route('threads.following') }}" class="text-primary hover:underline text-sm">
                                    View all threads followed &rarr;
                                </a>
                            </div>
                            @break
                    @endswitch
                </div>
            @endif
            </div>

        <!-- Entities Card: entities this user created, listed like the ones they follow (#2156) -->
        @if ($createdEntitiesCount > 0)
            <div class="card-tw xl:col-span-1">
                <div class="border-b border-border px-6 py-4">
                    <h3 class="text-lg font-semibold text-foreground">
                        Artists &amp; Venues
                        <span class="ml-1 px-2 py-0.5 bg-amber-500 text-black text-xs rounded-full font-semibold">{{ $createdEntitiesCount }}</span>
                    </h3>
                </div>
                <div class="p-6">
                    @include('entities.list-tw', ['entities' => $createdEntities])
                    <div class="mt-4 pt-4 border-t border-border">
                        <a href="{{ route('entities.index', ['filters' => ['created_by' => $user->id]]) }}" class="text-primary hover:underline text-sm">
                            View all &rarr;
                        </a>
                    </div>
                </div>
            </div>
        @endif
        </div>
    @endif
</div>

@stop

@section('scripts.footer')
<script>
$(document).ready(function() {
    // Dropzone is loaded on demand (#2175)
    if ($('#myDropzone').length) window.loadLibrary('Dropzone').then(function (Dropzone) {
        var myDropzone = new Dropzone('#myDropzone', {
            dictDefaultMessage: "Drop a file here to add a user profile picture. (5MB max)"
        });

        $('div.dz-default.dz-message').css({'color': '#9ca3af', 'opacity': 1, 'background-image': 'none'});

        myDropzone.options.addPhotosForm = {
            maxFilesize: 5,
            accept: ['.jpg','.png','.gif'],
            dictDefaultMessage: "Drop a file here to add a picture",
            init: function() {
                myDropzone.on("success", function(file) {
                    location.reload();
                });
                myDropzone.on("successmultiple", function(file) {
                    location.reload();
                });
                myDropzone.on("error", function(file, message) {
                    Swal.fire({
                        title: "Error",
                        text: "Error: " + message.message,
                        icon: "error",
                        confirmButtonColor: "#ef4444",
                        confirmButtonText: "Ok",
                    }).then(result => {
                        location.reload();
                    });
                });
            },
            success: console.log('Upload successful')
        };

        myDropzone.options.addPhotosForm.init();
    });
});
</script>
@stop
