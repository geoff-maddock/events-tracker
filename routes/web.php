<?php

/*
|--------------------------------------------------------------------------
| Application Routes
|--------------------------------------------------------------------------
|
| Here is where you can register all of the routes for an application.
| It's a breeze. Simply tell Laravel the URIs it should respond to
| and give it the controller to call when that URI is requested.
|
*/

// what is this  for?
use App\Models\Blog;
use App\Models\Comment;
use App\Models\Contact;
use App\Models\DiscordTarget;
use App\Models\Entity;
use App\Models\EntityType;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Link;
use App\Models\Location;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Photo;
use App\Models\Post;
use App\Models\Role;
use App\Models\Series;
use App\Models\Thread;
use App\Models\ThreadCategory;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// NOTE: we register `verify` routes explicitly below so that the
// `verification.verify` route gets the `signed` middleware. The version
// of Auth::routes(['verify' => true]) shipped by laravel/ui does NOT
// apply it, leaving accounts open to verification via crafted URLs.
Auth::routes();

// Sign in or sign up with a code sent by email (#2581). LoginCodes limits how many are sent
// and how often one may be tried; the throttle is only a backstop.
Route::controller(\App\Http\Controllers\Auth\LoginCodeController::class)->prefix('login/code')->name('login.code')->group(function () {
    Route::get('/', 'show');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/', 'send')->name('.send');
        Route::post('resend', 'resend')->name('.resend');
        Route::post('restart', 'restart')->name('.restart');
        Route::post('verify', 'verify')->name('.verify');
    });
});

// Returns a token bound to the caller's (possibly brand-new) session so a
// stale page can refresh its CSRF token without a full reload (issue #2089).
Route::get('csrf-token', function () {
    return response()->json(['token' => csrf_token()]);
})->name('csrf.token');

// The options of a long filter dropdown, fetched when it is opened (#2593)
Route::get('filter-options/{list}/{by}', \App\Http\Controllers\FilterOptionsController::class)
    ->middleware('throttle:60,1')
    ->name('filter-options');

// Email verification routes — `verification.verify` MUST be signed.
Route::get('email/verify', [\App\Http\Controllers\Auth\VerificationController::class, 'show'])
    ->name('verification.notice');
Route::get('email/verify/{id}/{hash}', [\App\Http\Controllers\Auth\VerificationController::class, 'verify'])
    ->middleware(['signed:relative', 'throttle:6,1'])
    ->name('verification.verify');
Route::post('email/resend', [\App\Http\Controllers\Auth\VerificationController::class, 'resend'])
    ->name('verification.resend');

// A guest's Follow or "I'm going" (#2578): only stores the intent, then sign in; the action
// itself is done after sign-in or verification (PendingActions)
Route::get('sign-in-to/{action}/{type}/{id}', [\App\Http\Controllers\PendingActionController::class, 'start'])
    ->where(['action' => 'follow|attend', 'type' => 'entity|series|tag|event', 'id' => '[0-9]+'])
    ->middleware('throttle:30,1')
    ->name('pending-action.start');

Route::view('/api/docs', 'docs.swagger');


Route::get('/', [\App\Http\Controllers\PagesController::class, 'home'])->name('home');
Route::get('/home', [\App\Http\Controllers\PagesController::class, 'home'])->name('pages.home');

// The page the Instagram bio link opens (#2580): what to follow, today and this weekend
Route::get('ig', [\App\Http\Controllers\InstagramLandingController::class, 'show'])->name('instagram.landing');
Route::post('ig/follow', [\App\Http\Controllers\InstagramLandingController::class, 'follow'])
    ->middleware('throttle:30,1')
    ->name('instagram.landing.follow');

Route::get('about', [\App\Http\Controllers\PagesController::class, 'about']);
Route::get('privacy', [\App\Http\Controllers\PagesController::class, 'privacy']);
Route::get('tos', [\App\Http\Controllers\PagesController::class, 'tos']);
Route::get('radar', [\App\Http\Controllers\PagesController::class, 'radar'])->middleware('auth')->name('radar');
Route::get('popular', [\App\Http\Controllers\PagesController::class, 'popular'])->name('pages.popular');

// Site-wide audio player (#2366): the queue is metadata only; sources resolve per entity (or per link in an event's description) and fetch from Bandcamp/SoundCloud, so they're throttled
Route::get('player', [\App\Http\Controllers\PlayerController::class, 'show'])->name('player.show');
Route::get('player/queue', [\App\Http\Controllers\PlayerController::class, 'queue'])->name('player.queue')->middleware('throttle:30,1');
Route::get('player/entities/{entity}/sources', [\App\Http\Controllers\PlayerController::class, 'sources'])->name('player.sources')->middleware('throttle:120,1');
Route::get('player/events/{event}/links/{hash}', [\App\Http\Controllers\PlayerController::class, 'linkSources'])->name('player.link-sources')->where('hash', '[0-9a-f]{40}')->middleware('throttle:120,1');

// Trial of a player that survives page changes (#2607); a 404 unless PLAYER_TRIAL_ENABLED is set
Route::get('player-trial/{page?}', [\App\Http\Controllers\PlayerTrialController::class, 'show'])->name('player.trial')->whereNumber('page');
Route::get('player-trial/bandcamp', [\App\Http\Controllers\PlayerTrialController::class, 'bandcamp'])->name('player.trial.bandcamp')->middleware('throttle:30,1');
Route::post('player-trial/{page}', [\App\Http\Controllers\PlayerTrialController::class, 'store'])->name('player.trial.store')->whereNumber('page');

// Post-signup "Getting To Know You" onboarding (issue #901)
Route::middleware('auth')->group(function () {
    Route::get('onboarding/data', [\App\Http\Controllers\OnboardingController::class, 'data'])->name('onboarding.data');
    Route::post('onboarding/follow', [\App\Http\Controllers\OnboardingController::class, 'store'])->name('onboarding.store');
    Route::post('onboarding/dismiss', [\App\Http\Controllers\OnboardingController::class, 'dismiss'])->name('onboarding.dismiss');
    // the follow card on an event its creator has just added (#2602)
    Route::post('onboarding/events/{event}/follow', [\App\Http\Controllers\OnboardingController::class, 'followFromEvent'])->name('onboarding.event.follow');
    Route::post('onboarding/events/{event}/close', [\App\Http\Controllers\OnboardingController::class, 'closeEventOffer'])->name('onboarding.event.close');
    // "Pick what to follow" in the Essential Events email (#2102): open the picker, even if dismissed before
    Route::get('onboarding', fn () => redirect('/')->with('show_onboarding', true))->name('onboarding.open');
});

// Admin reporting over collected feedback (issue #1998).
// Registered before the feedback/{invitation} wildcard below.
Route::get('feedback/responses', [\App\Http\Controllers\FeedbackAdminController::class, 'index'])
    ->name('feedback.admin.index')->middleware(['auth', 'can:admin']);
Route::get('feedback/responses/export', [\App\Http\Controllers\FeedbackAdminController::class, 'export'])
    ->name('feedback.admin.export')->middleware(['auth', 'can:admin']);
Route::get('feedback/summary', [\App\Http\Controllers\FeedbackAdminController::class, 'summary'])
    ->name('feedback.admin.summary')->middleware(['auth', 'can:admin']);
Route::get('feedback/responses/{surveyResponse}', [\App\Http\Controllers\FeedbackAdminController::class, 'show'])
    ->name('feedback.admin.show')->middleware(['auth', 'can:admin']);
Route::patch('feedback/responses/{surveyResponse}', [\App\Http\Controllers\FeedbackAdminController::class, 'update'])
    ->name('feedback.admin.update')->middleware(['auth', 'can:admin']);

// Proactive feedback interview (issue #1998).
// Invitations bind by token, not id — the literal paths must be registered
// before feedback/{invitation} so they aren't swallowed by the wildcard.
Route::middleware('auth')->group(function () {
    Route::get('feedback/prompt', [\App\Http\Controllers\FeedbackController::class, 'prompt'])->name('feedback.prompt');
    Route::post('feedback/opt-out', [\App\Http\Controllers\FeedbackController::class, 'optOut'])->name('feedback.optOut');
    Route::post('feedback/{invitation}/shown', [\App\Http\Controllers\FeedbackController::class, 'shown'])->name('feedback.shown');
    Route::post('feedback/{invitation}/snooze', [\App\Http\Controllers\FeedbackController::class, 'snooze'])->name('feedback.snooze');
    Route::post('feedback/{invitation}/dismiss', [\App\Http\Controllers\FeedbackController::class, 'dismiss'])->name('feedback.dismiss');
    Route::post('feedback/{invitation}', [\App\Http\Controllers\FeedbackController::class, 'store'])->name('feedback.store');
    Route::get('feedback/{invitation}', [\App\Http\Controllers\FeedbackController::class, 'show'])->name('feedback.show');
});

Route::get('help', [\App\Http\Controllers\PagesController::class, 'help']);
Route::get('api-guide', [\App\Http\Controllers\PagesController::class, 'apiGuide'])->name('pages.apiGuide');
Route::get('all-modules', [\App\Http\Controllers\PagesController::class, 'allModules'])->name('pages.allModules');

Route::get('calendar', [\App\Http\Controllers\CalendarController::class, 'index'])->name('calendar');
Route::get('calendar/by-date/{year}/{month?}/{day?}', [\App\Http\Controllers\CalendarController::class, 'indexByDate'])->name('calendar.byDate')
    ->where('year', '[1-9][0-9][0-9][0-9]')
    ->where('month', '(0?[1-9]|1[012])$')
    ->where('day', '[0-3][0-9]');
Route::get('calendar/tag/{tag}', [\App\Http\Controllers\CalendarController::class, 'calendarTags'])->name('calendar.tag');
Route::get('tag-calendar', [\App\Http\Controllers\CalendarController::class, 'calendarTagOnly'])->name('tag-calendar');
Route::get('calendar/related-to/{slug}', [\App\Http\Controllers\CalendarController::class, 'calendarRelatedTo']);
Route::get('calendar/free', [\App\Http\Controllers\CalendarController::class, 'calendarFree'])->name('calendar.free');
Route::get('calendar/attending', [\App\Http\Controllers\CalendarController::class, 'calendarAttending'])->name('calendar.attending');
Route::get('calendar/type/{tag}', [\App\Http\Controllers\CalendarController::class, 'calendarEventTypes'])->name('calendar.type');
Route::get('calendar/min-age/{age}', [\App\Http\Controllers\CalendarController::class, 'calendarMinAge'])->name('calendar.minAge');

Route::get('search', [\App\Http\Controllers\PagesController::class, 'search'])->name('pages.search');

// these relate events in bulk, so POST only: a GET could be triggered by a link or image (#2345)
Route::post('auto-relate-entity/{id}', [
    'as' => 'pages.relate',
    'uses' => '\App\Http\Controllers\PagesController@autoRelateEntity',
]);

Route::post('auto-relate-series/{id}', [
    'as' => 'pages.relateSeries',
    'uses' => '\App\Http\Controllers\PagesController@autoRelateSeries',
]);

Route::match(['get', 'post'], 'activity/filter', ['as' => 'activities.filter', 'uses' => '\App\Http\Controllers\ActivityController@index']);
Route::get('activity', [\App\Http\Controllers\ActivityController::class, 'index'])->name('activities.index');
Route::get('activity/graph', [\App\Http\Controllers\ActivityController::class, 'graph'])->name('activities.graph')->middleware(['auth', 'can:admin']);
Route::get('activity/graph/export', [\App\Http\Controllers\ActivityController::class, 'exportGraph'])->name('activities.graph.export')->middleware(['auth', 'can:admin']);
Route::get('activity/reset', ['as' => 'activities.reset', 'uses' => '\App\Http\Controllers\ActivityController@reset']);
Route::get('activity/rpp-reset', ['as' => 'activities.rppReset', 'uses' => '\App\Http\Controllers\ActivityController@rppReset']);

Route::get('tools', [\App\Http\Controllers\PagesController::class, 'tools'])->name('pages.tools');
// the invite form lives on the admin tools page; it sends mail, so it is gated and throttled (#2165)
Route::post('invite', [\App\Http\Controllers\PagesController::class, 'invite'])->name('pages.invite')->middleware(['auth', 'can:show_admin', 'throttle:10,60']);

Route::bind('users', function ($id) {
    return App\Models\User::whereId($id)->firstOrFail();
});

Route::post('impersonate/{user}', function (User $user) {
    // an admin may not become another admin or a super_admin; only a super_admin can (#2166)
    abort_if($user->isAdmin() && !Auth::user()?->isSuperAdmin(), 403);

    Auth::login($user);

    return redirect('/');
})->middleware('can:admin')->name('user.impersonate');

Route::post('users/{id}/photos', [\App\Http\Controllers\UsersController::class, 'addPhoto']);

Route::post('users/{id}/activate', [
    'as' => 'users.activate',
    'uses' => '\App\Http\Controllers\UsersController@activate',
])->middleware(['auth', 'can:grant_access']);

Route::post('users/{id}/reminder', [
    'as' => 'users.reminder',
    'uses' => '\App\Http\Controllers\UsersController@reminder',
])->middleware(['auth', 'can:grant_access']);

// Self-service as well as admin: the profile page offers "Send Weekly Update"
// to the account owner, so the owner-or-grant_access check lives in the
// controller rather than in a can:grant_access middleware.
Route::post('users/{id}/weekly', [
    'as' => 'users.weekly',
    'uses' => '\App\Http\Controllers\UsersController@weekly',
])->middleware('auth');

Route::post('users/{id}/suspend', [
    'as' => 'users.suspend',
    'uses' => '\App\Http\Controllers\UsersController@suspend',
])->middleware(['auth', 'can:grant_access']);

Route::get('users/{id}/ical', [
    'as' => 'users.ical',
    'uses' => '\App\Http\Controllers\UsersController@ical',
]);

Route::post('users/{id}/delete', [
    'as' => 'users.delete',
    'uses' => '\App\Http\Controllers\UsersController@delete',
])->middleware(['auth', 'can:grant_access']);

Route::get('users/{id}/reset-password', [
    'as' => 'users.showResetPassword',
    'uses' => '\App\Http\Controllers\UsersController@showResetPassword',
])->middleware('can:grant_access');

Route::post('users/{id}/reset-password', [
    'as' => 'users.resetPassword',
    'uses' => '\App\Http\Controllers\UsersController@resetPassword',
])->middleware('can:grant_access');

Route::post('users/{id}/export-data', [
    'as' => 'users.exportData',
    'uses' => '\App\Http\Controllers\UsersController@exportData',
])->middleware('auth');

Route::post('users/{id}/restart-onboarding', [
    'as' => 'users.restartOnboarding',
    'uses' => '\App\Http\Controllers\UsersController@restartOnboarding',
])->middleware('auth');

Route::get('exports/download/{filename}', [
    'as' => 'exports.download',
    'uses' => '\App\Http\Controllers\UsersController@downloadExport',
])->middleware('signed');

Route::post('purge', [\App\Http\Controllers\UsersController::class, 'purge'])->name('users.purge')->middleware(['auth', 'can:grant_access']);

Route::match(['get', 'post'], 'users/{id}/attending', [\App\Http\Controllers\EventsController::class, 'indexUserAttending'])->name('users.attending');
Route::match(['get', 'post'], 'users/{id}/attending-ical', [\App\Http\Controllers\EventsController::class, 'indexUserAttendingIcal'])->name('users.attendingIcal');
Route::match(['get', 'post'], 'users/{id}/interested-ical', [\App\Http\Controllers\EventsController::class, 'indexUserInterestedIcal'])->name('users.interestedIcal');
Route::post('users/{id}/reset-user-attending', ['as' => 'users.resetUserAttending', 'uses' => '\App\Http\Controllers\EventsController@resetUserAttending']);
Route::get('users/{id}/rpp-reset-user-attending', ['as' => 'users.rppResetUserAttending', 'uses' => '\App\Http\Controllers\EventsController@rppResetUserAttending']);

// the same sign-in requirement as the users index these belong to
Route::match(['get', 'post'], 'users/filter', ['as' => 'users.filter', 'uses' => '\App\Http\Controllers\UsersController@filter'])->middleware('auth');
Route::get('users/reset', ['as' => 'users.reset', 'uses' => '\App\Http\Controllers\UsersController@reset'])->middleware('auth');
Route::get('users/rpp-reset', ['as' => 'users.rppReset', 'uses' => '\App\Http\Controllers\UsersController@rppReset'])->middleware('auth');

// admin review of recent signups (#2312); before users/{user} so "signups" isn't read as a user
Route::get('users/signups', [\App\Http\Controllers\SignupReviewController::class, 'index'])->name('users.signups')->middleware(['auth', 'can:grant_access']);
Route::post('users/signups', [\App\Http\Controllers\SignupReviewController::class, 'update'])->name('users.signups.update')->middleware(['auth', 'can:grant_access']);

Route::resource('users', \App\Http\Controllers\UsersController::class)->except(['show'])->middleware('auth');
Route::get('users/{user}', [\App\Http\Controllers\UsersController::class, 'show'])->name('users.show');

// Wrapped: a user's year in review, private to them and admins (#2507)
Route::get('users/{user}/wrapped/{year?}', [\App\Http\Controllers\WrappedController::class, 'show'])
    ->name('users.wrapped')->where(['user' => '[0-9]+', 'year' => '[0-9]+'])->middleware('auth');
Route::get('users/{user}/wrapped/{year}/image', [\App\Http\Controllers\WrappedController::class, 'image'])
    ->name('users.wrapped.image')->where(['user' => '[0-9]+', 'year' => '[0-9]+'])->middleware('auth');
Route::post('users/{user}/wrapped/{year}/dismiss', [\App\Http\Controllers\WrappedController::class, 'dismiss'])
    ->name('users.wrapped.dismiss')->where(['user' => '[0-9]+', 'year' => '[0-9]+'])->middleware('auth');
// Wrapped of things that aren't users (#2521). Opening one can build it and its photos are fetched through the site, so both are throttled.
// A tag's is for anyone (#2523)...
Route::get('tags/{tag}/wrapped/{year?}', [\App\Http\Controllers\SubjectWrappedController::class, 'tag'])
    ->name('tags.wrapped')->where(['year' => '[0-9]+'])->middleware('throttle:30,1,wrapped-page');
// ...of an entity or a series, for whoever can edit it until one of them makes it public (#2522, #2524)
Route::get('entities/{entity}/wrapped/{year?}', [\App\Http\Controllers\SubjectWrappedController::class, 'entity'])
    ->name('entities.wrapped')->where(['year' => '[0-9]+'])->middleware('throttle:30,1,wrapped-page');
Route::get('series/{series}/wrapped/{year?}', [\App\Http\Controllers\SubjectWrappedController::class, 'series'])
    ->name('series.wrapped')->where(['year' => '[0-9]+'])->middleware('throttle:30,1,wrapped-page');
Route::post('wrapped/{wrapped}/public', [\App\Http\Controllers\SubjectWrappedController::class, 'publish'])
    ->name('wrapped.publish')->where(['wrapped' => '[0-9]+'])->middleware('auth');
// ...and of the whole site, for anyone (#2525)
Route::get('wrapped/{year?}', [\App\Http\Controllers\SubjectWrappedController::class, 'site'])
    ->name('wrapped.site')->where(['year' => '[0-9]+'])->middleware('throttle:30,1,wrapped-page');
Route::get('wrapped/{wrapped}/image', [\App\Http\Controllers\SubjectWrappedController::class, 'image'])
    ->name('wrapped.image')->where(['wrapped' => '[0-9]+'])->middleware('throttle:300,1,wrapped-image');
// Event posters: a list of upcoming events as a picture to save and share.
// Admins only for now; every poster route is in this group.
Route::middleware(['auth', 'can:admin'])->group(function () {
    Route::middleware('throttle:60,1,poster-page')->group(function () {
        Route::get('posters/when/{window}', [\App\Http\Controllers\PosterController::class, 'window'])->name('posters.window');
        Route::get('posters/events', [\App\Http\Controllers\PosterController::class, 'events'])->name('posters.events');
        Route::get('posters/following', [\App\Http\Controllers\PosterController::class, 'following'])->name('posters.following');
        Route::get('events/poster', [\App\Http\Controllers\EventsController::class, 'poster'])->name('posters.list');
        Route::get('events/attending/poster', [\App\Http\Controllers\EventsController::class, 'posterAttending'])->name('posters.attending');
        Route::get('tags/{tag}/poster', [\App\Http\Controllers\PosterController::class, 'tag'])->name('posters.tag');
        Route::get('entities/{entity}/poster', [\App\Http\Controllers\PosterController::class, 'entity'])->name('posters.entity');
        Route::get('series/{series}/poster', [\App\Http\Controllers\PosterController::class, 'series'])->name('posters.series');
    });
    Route::get('posters/photo/{event:id}', [\App\Http\Controllers\PosterController::class, 'photo'])
        ->name('posters.photo')->whereNumber('event')->middleware('throttle:300,1,poster-photo');
});
// what people search for and don't find (#2624)
Route::get('admin/searches', [\App\Http\Controllers\SearchReportController::class, 'index'])
    ->name('searches.index')->middleware(['auth', 'can:admin']);
Route::get('admin/wrapped', [\App\Http\Controllers\WrappedAdminController::class, 'index'])
    ->name('wrapped.admin.index')->middleware(['auth', 'can:admin']);
Route::post('admin/wrapped/{user}/{year}/regenerate', [\App\Http\Controllers\WrappedAdminController::class, 'regenerate'])
    ->name('wrapped.admin.regenerate')->where(['user' => '[0-9]+', 'year' => '[0-9]+'])->middleware(['auth', 'can:admin']);

// Entity outreach: who to write to next, and how reachable the pages are
Route::get('admin/outreach', [\App\Http\Controllers\OutreachController::class, 'todo'])
    ->name('outreach.todo')->middleware(['auth', 'can:admin']);
Route::get('admin/outreach/coverage', [\App\Http\Controllers\OutreachController::class, 'coverage'])
    ->name('outreach.coverage')->middleware(['auth', 'can:admin']);
Route::get('admin/outreach/log', [\App\Http\Controllers\OutreachController::class, 'log'])
    ->name('outreach.log')->middleware(['auth', 'can:admin']);
Route::get('admin/outreach/follow-ups', [\App\Http\Controllers\OutreachController::class, 'followUps'])
    ->name('outreach.follow-ups')->middleware(['auth', 'can:admin']);
Route::post('admin/outreach/entities/{entity}/discover', [\App\Http\Controllers\OutreachController::class, 'discover'])
    ->name('outreach.entities.discover')->middleware(['auth', 'can:admin']);
// the send helper: write to one page from your own mail app or Instagram, then log it
Route::get('admin/outreach/entities/{entity}', [\App\Http\Controllers\OutreachMessagesController::class, 'show'])
    ->name('outreach.entities.show')->middleware(['auth', 'can:admin']);
Route::post('admin/outreach/entities/{entity}/messages', [\App\Http\Controllers\OutreachMessagesController::class, 'store'])
    ->name('outreach.messages.store')->middleware(['auth', 'can:admin']);
Route::post('admin/outreach/messages/{message}/sent', [\App\Http\Controllers\OutreachMessagesController::class, 'sent'])
    ->name('outreach.messages.sent')->whereNumber('message')->middleware(['auth', 'can:admin']);
Route::post('admin/outreach/messages/{message}/send', [\App\Http\Controllers\OutreachMessagesController::class, 'send'])
    ->name('outreach.messages.send')->whereNumber('message')->middleware(['auth', 'can:admin']);
Route::delete('admin/outreach/messages/{message}', [\App\Http\Controllers\OutreachMessagesController::class, 'destroy'])
    ->name('outreach.messages.destroy')->whereNumber('message')->middleware(['auth', 'can:admin']);
Route::patch('admin/outreach/messages/{message}', [\App\Http\Controllers\OutreachMessagesController::class, 'update'])
    ->name('outreach.messages.update')->whereNumber('message')->middleware(['auth', 'can:admin']);
Route::post('admin/outreach/entities/{entity}/allow-contact', [\App\Http\Controllers\OutreachMessagesController::class, 'allowContact'])
    ->name('outreach.entities.allow-contact')->middleware(['auth', 'can:admin']);
// the message templates the send helper fills in
Route::resource('admin/outreach/templates', \App\Http\Controllers\OutreachTemplatesController::class)
    ->except('show')->names('outreach.templates')->parameters(['templates' => 'template'])
    ->middleware(['auth', 'can:admin']);
// the review queue for discovered addresses; there is deliberately no bulk accept
Route::get('admin/outreach/review', [\App\Http\Controllers\OutreachSuggestionsController::class, 'index'])
    ->name('outreach.review')->middleware(['auth', 'can:admin']);
Route::post('admin/outreach/suggestions/reject-shown', [\App\Http\Controllers\OutreachSuggestionsController::class, 'rejectShown'])
    ->name('outreach.suggestions.reject-shown')->middleware(['auth', 'can:admin']);
Route::post('admin/outreach/suggestions/{suggestion}/accept', [\App\Http\Controllers\OutreachSuggestionsController::class, 'accept'])
    ->name('outreach.suggestions.accept')->whereNumber('suggestion')->middleware(['auth', 'can:admin']);
Route::post('admin/outreach/suggestions/{suggestion}/reject', [\App\Http\Controllers\OutreachSuggestionsController::class, 'reject'])
    ->name('outreach.suggestions.reject')->whereNumber('suggestion')->middleware(['auth', 'can:admin']);

Route::get('profile/{user}', [\App\Http\Controllers\UsersController::class, 'show'])->name('users.profile-show');
Route::get('profile', [\App\Http\Controllers\UsersController::class, 'profile'])->name('users.profile');
// PHOTOS
Route::get('photos/reset', ['as' => 'photos.reset', 'uses' => '\App\Http\Controllers\PhotosController@reset']);
Route::get('photos/rpp-reset', ['as' => 'photos.rppReset', 'uses' => '\App\Http\Controllers\PhotosController@rppReset']);
Route::delete('photos/{id}', [\App\Http\Controllers\PhotosController::class, 'destroy']);
Route::post('photos/{id}/set-primary', [\App\Http\Controllers\PhotosController::class, 'setPrimary']);
Route::post('photos/{id}/unset-primary', [\App\Http\Controllers\PhotosController::class, 'unsetPrimary']);
Route::post('photos/{id}/set-event', [\App\Http\Controllers\PhotosController::class, 'setEvent']);
Route::post('photos/{id}/unset-event', [\App\Http\Controllers\PhotosController::class, 'unsetEvent']);
Route::get('photos/tag/{tag}', [\App\Http\Controllers\PhotosController::class, 'indexTags'])->name('photos.tag');

Route::match(['get', 'post'], 'photos/filter', ['as' => 'photos.filter', 'uses' => '\App\Http\Controllers\PhotosController@filter']);

Route::bind('photos', function ($id) {
    return Photo::whereId($id)->firstOrFail();
});

Route::resource('photos', \App\Http\Controllers\PhotosController::class)->only(['index', 'show', 'destroy']);

// EVENTS
Route::get('events/create-series', [
    'as' => 'events.createSeries',
    'uses' => '\App\Http\Controllers\EventsController@createSeries',
]);
Route::get('events/create-thread', [
    'as' => 'events.createThread',
    'uses' => '\App\Http\Controllers\EventsController@createThread',
]);

Route::get('events/{id}/duplicate', [
    'as' => 'events.duplicate',
    'uses' => '\App\Http\Controllers\EventsController@duplicate',
]);

Route::get('events/tonight', [\App\Http\Controllers\EventTimeWindowController::class, 'show'])->defaults('window', 'tonight')->name('events.tonight');
// The old /events/today window duplicated /events/tonight on most days; keep
// the URL alive for existing links and indexed results.
Route::permanentRedirect('events/today', 'events/tonight')->name('events.today');
Route::get('events/this-weekend', [\App\Http\Controllers\EventTimeWindowController::class, 'show'])->defaults('window', 'this-weekend')->name('events.thisWeekend');
Route::get('events/this-week', [\App\Http\Controllers\EventTimeWindowController::class, 'show'])->defaults('window', 'this-week')->name('events.thisWeek');
Route::get('events/graph', [\App\Http\Controllers\EventGraphController::class, 'graph'])->name('events.graph')->middleware(['auth', 'can:admin']);
Route::get('events/graph/export', [\App\Http\Controllers\EventGraphController::class, 'exportGraph'])->name('events.graph.export')->middleware(['auth', 'can:admin']);
// the Event Grid is now the "posters" card view of the lists themselves (#2533)
Route::get('events/grid/{path?}', \App\Http\Controllers\EventGridRedirectController::class)
    ->where('path', '(tag|related-to|type|series)/[^/]+|by-date/[0-9]{4}(/[0-9]{1,2}){0,2}|apply-filter')
    ->name('events.gridRedirect');
Route::match(['get', 'post'], 'events/photos', [\App\Http\Controllers\EventsController::class, 'indexPhoto'])->name('events.photo');
Route::get('events/future', [\App\Http\Controllers\EventsController::class, 'indexFuture'])->name('events.future');
Route::get('events/upcoming/{date?}', [\App\Http\Controllers\EventsController::class, 'indexUpcoming'])->name('events.upcoming');
// the fragments the home page used to fetch (#2549): old addresses go to the pages that replaced them
Route::get('events/add/{date}', fn (string $date) => redirect()->route('events.upcoming', ['date' => $date], 301))
    ->where('date', '[1-2][0-9][0-9][0-9][0-3][0-9][0-9][0-9]')->name('events.add');
Route::get('events/past', [\App\Http\Controllers\EventsController::class, 'indexPast']);
Route::get('events/week', [\App\Http\Controllers\EventsController::class, 'indexWeek'])->name('events.week');
Route::get('events/starting/{date}', [\App\Http\Controllers\EventsController::class, 'indexStarting'])
    ->where('date', '[0-9]{8}|[0-9]{4}-[0-9]{2}-[0-9]{2}');
Route::get('events/{id}/load-embeds', [\App\Http\Controllers\EventsController::class, 'loadEmbeds']);
Route::get('events/{id}/load-minimal-embeds', [\App\Http\Controllers\EventsController::class, 'loadMinimalEmbeds']);
Route::get('events/{slug}/minimal-embeds', [\App\Http\Controllers\EventsController::class, 'loadMinimalEmbedsBySlug']);
Route::get('events/{slug}/embeds', [\App\Http\Controllers\EventsController::class, 'loadEmbedsBySlug']);
Route::get('events/by-date/{year}/{month?}/{day?}', [\App\Http\Controllers\EventsController::class, 'indexByDate'])
    ->where('year', '[1-9][0-9][0-9][0-9]')
    ->where('month', '(0?[1-9]|1[012])$')
    ->where('day', '(0?[1-9]|[12][0-9]|3[01])');
Route::get('events/day/{day}', fn (string $day) => redirect('/events/by-date/'.str_replace('-', '/', $day), 301))->name('events.day')
    ->where('day', '[12][0-9]{3}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])');
Route::match(['get', 'post'], 'events/attending', [\App\Http\Controllers\EventsController::class, 'indexAttending'])->name('events.attending');
Route::match(['get', 'post'], 'events/filter', ['as' => 'events.filter', 'uses' => '\App\Http\Controllers\EventsController@filter']);
Route::get('events/apply-filter', ['as' => 'events.applyFilterFromUrl', 'uses' => '\App\Http\Controllers\EventsController@applyFilterFromUrl']);
Route::get('events/reset', ['as' => 'events.reset', 'uses' => '\App\Http\Controllers\EventsController@reset']);
Route::get('events/rpp-reset', ['as' => 'events.rppReset', 'uses' => '\App\Http\Controllers\EventsController@rppReset']);

// POST to Instagram; these publish to the site's accounts, so they are POST + auth and check ownership in the controller
Route::post('events/{id}/instagram-post', [\App\Http\Controllers\EventInstagramController::class, 'postCarouselToInstagram'])->name('events.instagramPost')->middleware('auth');
Route::post('events/{id}/instagram-story-post', [\App\Http\Controllers\EventInstagramController::class, 'postStoryToInstagram'])->name('events.instagramStoryPost')->middleware('auth');
Route::post('events/{id}/instagram-post-single', [\App\Http\Controllers\EventInstagramController::class, 'postToInstagram'])->name('events.instagramPostSingle')->middleware('auth');
Route::post('events/instagram-post-week', [\App\Http\Controllers\EventInstagramController::class, 'postWeekToInstagram'])->name('events.instagramPostWeek')->middleware('auth');
Route::post('events/instagram-weekend-preview', [\App\Http\Controllers\EventInstagramController::class, 'postWeekendPreviewToInstagram'])->name('events.instagramWeekendPreview')->middleware('auth');
Route::post('events/instagram-todays-preview', [\App\Http\Controllers\EventInstagramController::class, 'postTodaysPreviewToInstagram'])->name('events.instagramTodaysPreview')->middleware('auth');

// POST to Discord (issue #2058). POST, not GET — this leaves the server.
Route::post('events/{id}/discord-post', [\App\Http\Controllers\EventDiscordController::class, 'store'])
    ->name('events.discordPost');

// Background job status + notifications
Route::get('job-status', [\App\Http\Controllers\JobStatusController::class, 'index'])->name('job-status.index');
Route::get('job-status/{id}', [\App\Http\Controllers\JobStatusController::class, 'show'])->name('job-status.show')->where('id', '[0-9]+');
Route::post('job-status/notifications/read', [\App\Http\Controllers\JobStatusController::class, 'markNotificationsRead'])->name('job-status.notifications.read');

Route::get('events/tag/{tag}', [\App\Http\Controllers\EventsController::class, 'indexTags'])->name('events.tag');
Route::get('events/venue/{slug}', [\App\Http\Controllers\EventsController::class, 'indexVenues'])->name('events.venue');
Route::get('events/related-to/{slug}', [\App\Http\Controllers\EventsController::class, 'indexRelatedTo'])->name('events.relatedto');
Route::get('events/type/{slug}', [\App\Http\Controllers\EventsController::class, 'indexTypes']);
Route::get('events/series/{slug}', [\App\Http\Controllers\EventsController::class, 'indexSeries']);
Route::get('events/feed', [\App\Http\Controllers\EventsController::class, 'feed']);
Route::get('events/ical', [\App\Http\Controllers\EventsController::class, 'indexIcal'])->name('events.indexIcal');
Route::get('events/{event}/ical', [\App\Http\Controllers\EventsController::class, 'ical'])->name('events.ical');
Route::get('events/feed/tag/{tag}', [\App\Http\Controllers\EventsController::class, 'feedTags']);
Route::get('events/brief-text', [\App\Http\Controllers\EventsController::class, 'briefText']);
Route::get(
    'events/export',
    [
        'as' => 'events.export',
        'uses' => '\App\Http\Controllers\EventsController@export',
    ]
);
Route::get(
    'events/export-attending',
    [
        'as' => 'events.export.attending',
        'uses' => '\App\Http\Controllers\EventsController@exportAttending',
    ]
)->middleware('auth');

Route::get('events/{id}/generate-image', [
    'as' => 'events.generateImage',
    'uses' => '\App\Http\Controllers\EventsController@generateImage',
])->middleware('throttle:10,1');

Route::get('events/{id}/import-photo', [
    'as' => 'events.importPhoto',
    'uses' => '\App\Http\Controllers\EventsController@importPhoto',
]);

Route::post('events/{id}/attend', [
    'as' => 'events.attend',
    'uses' => '\App\Http\Controllers\EventsController@attend',
]);

Route::post('events/{id}/unattend', [
    'as' => 'events.unattend',
    'uses' => '\App\Http\Controllers\EventsController@unattend',
]);

Route::post('events/{id}/photos', [\App\Http\Controllers\EventsController::class, 'addPhoto']);

// Image analysis – returns data extracted from an uploaded image as JSON,
// and stashes the image so it can be attached when the record is created.
Route::post('images/analyze', [\App\Http\Controllers\ImageAnalysisController::class, 'analyze'])
    ->middleware('throttle:20,1')->name('images.analyze');
Route::post('images/stash', [\App\Http\Controllers\ImageAnalysisController::class, 'stash'])
    ->middleware('throttle:60,1')->name('images.stash');

// DEPRECATED alias, kept for one release so pages loaded before images.analyze
// shipped keep working. Remove together with the flyer_temp_token field.
Route::post('events/analyze-flyer', [\App\Http\Controllers\ImageAnalysisController::class, 'analyze'])
    ->middleware('throttle:20,1')->name('events.analyzeFlyer');

//Default resource for events
Route::resource('events', \App\Http\Controllers\EventsController::class);

// FORUMS
Route::bind('forums', function ($id) {
    return Forum::whereId($id)->firstOrFail();
});

// legacy alias; indexAll was a byte-for-byte copy of index, so consolidate on the index URL
Route::permanentRedirect('forums/all', '/forums');
Route::match(['get', 'post'], 'forums/filter', ['as' => 'forums.filter', 'uses' => '\App\Http\Controllers\ForumsController@filter']);
Route::get('forums/reset', ['as' => 'forums.reset', 'uses' => '\App\Http\Controllers\ForumsController@reset']);
Route::get('forums/rpp-reset', ['as' => 'forums.rppReset', 'uses' => '\App\Http\Controllers\ForumsController@rppReset']);
Route::resource('forums', \App\Http\Controllers\ForumsController::class);

// THREADS
Route::match(['get', 'post'], 'threads/following', [\App\Http\Controllers\ThreadsController::class, 'indexFollowing'])->name('threads.following')->middleware('auth');

Route::bind('threads', function ($id) {
    return Thread::whereId($id)->firstOrFail();
});

Route::get('threads/all', [\App\Http\Controllers\ThreadsController::class, 'indexAll']);
Route::get('threads/category/{slug}', [\App\Http\Controllers\ThreadsController::class, 'indexCategories']);
Route::get('threads/tag/{tag}', [\App\Http\Controllers\ThreadsController::class, 'indexTags'])->name('threads.tag');
Route::get('threads/series/{tag}', [\App\Http\Controllers\ThreadsController::class, 'indexSeries'])->name('threads.series');
Route::get('threads/related-to/{slug}', [\App\Http\Controllers\ThreadsController::class, 'indexRelatedTo']);
Route::post('threads/{thread}/posts', [\App\Http\Controllers\PostsController::class, 'store'])->middleware('throttle:content-writes');
Route::post('threads/{id}/lock', [\App\Http\Controllers\ThreadsController::class, 'lock'])->name('threads.lock');
Route::post('threads/{id}/unlock', [\App\Http\Controllers\ThreadsController::class, 'unlock'])->name('threads.unlock');

Route::match(['get', 'post'], 'threads/filter', ['as' => 'threads.filter', 'uses' => '\App\Http\Controllers\ThreadsController@filter']);
Route::get('threads/reset', ['as' => 'threads.reset', 'uses' => '\App\Http\Controllers\ThreadsController@reset']);
Route::get('threads/rpp-reset', ['as' => 'threads.rppReset', 'uses' => '\App\Http\Controllers\ThreadsController@rppReset']);

Route::post('threads/{id}/like', [
    'as' => 'threads.like',
    'uses' => '\App\Http\Controllers\ThreadsController@like',
]);

Route::post('threads/{id}/unlike', [
    'as' => 'threads.unlike',
    'uses' => '\App\Http\Controllers\ThreadsController@unlike',
]);

Route::post('threads/{id}/follow', [
    'as' => 'threads.follow',
    'uses' => '\App\Http\Controllers\ThreadsController@follow',
]);

Route::post('threads/{id}/unfollow', [
    'as' => 'threads.unfollow',
    'uses' => '\App\Http\Controllers\ThreadsController@unfollow',
]);

Route::resource('threads', \App\Http\Controllers\ThreadsController::class)->middlewareFor('store', 'throttle:content-writes');

// POSTS
Route::match(['get', 'post'], 'posts/filter', ['as' => 'posts.filter', 'uses' => '\App\Http\Controllers\PostsController@filter']);
Route::get('posts/reset', ['as' => 'posts.reset', 'uses' => '\App\Http\Controllers\PostsController@reset']);
Route::get('posts/rpp-reset', ['as' => 'posts.rppReset', 'uses' => '\App\Http\Controllers\PostsController@rppReset']);
Route::get('posts/tag/{tag}', [\App\Http\Controllers\PostsController::class, 'indexTags'])->name('posts.tag');
// legacy alias; indexAll was a byte-for-byte copy of index, so consolidate on the index URL
Route::permanentRedirect('posts/all', '/posts');

Route::bind('posts', function ($id) {
    return Post::whereId($id)->firstOrFail();
});

Route::post('posts/{id}/like', [
    'as' => 'posts.like',
    'uses' => '\App\Http\Controllers\PostsController@like',
]);

Route::post('posts/{id}/unlike', [
    'as' => 'posts.unlike',
    'uses' => '\App\Http\Controllers\PostsController@unlike',
]);

Route::resource('posts', \App\Http\Controllers\PostsController::class)->except(['create'])->middlewareFor('store', 'throttle:content-writes');

// THREAD CATEGORIES
Route::get('categories/all', [\App\Http\Controllers\CategoriesController::class, 'indexAll']);
Route::match(['get', 'post'], 'categories/filter', ['as' => 'categories.filter', 'uses' => '\App\Http\Controllers\CategoriesController@filter']);
Route::get('categories/reset', ['as' => 'categories.reset', 'uses' => '\App\Http\Controllers\CategoriesController@reset']);
Route::get('categories/rpp-reset', ['as' => 'categories.rppReset', 'uses' => '\App\Http\Controllers\CategoriesController@rppReset']);

Route::bind('categories', function ($id) {
    return ThreadCategory::whereId($id)->firstOrFail();
});

Route::resource('categories', \App\Http\Controllers\CategoriesController::class);

// DISCORD TARGETS (issue #2058). Admin-gated in the controller constructor.
// Non-resource routes first, so 'test'/'toggle' aren't swallowed by show.
Route::post('discord-targets/{discordTarget}/test', [\App\Http\Controllers\DiscordTargetsController::class, 'test'])
    ->name('discord-targets.test');
Route::post('discord-targets/{discordTarget}/toggle', [\App\Http\Controllers\DiscordTargetsController::class, 'toggle'])
    ->name('discord-targets.toggle');

Route::bind('discordTarget', function ($id) {
    return DiscordTarget::whereId($id)->firstOrFail();
});

Route::resource('discord-targets', \App\Http\Controllers\DiscordTargetsController::class)
    ->parameters(['discord-targets' => 'discordTarget']);

// BLOGS
// legacy alias; BlogsController never had an indexAll, so this 500'd — send it to the index
Route::permanentRedirect('blogs/all', '/blogs');
Route::match(['get', 'post'], 'blogs/filter', ['as' => 'blogs.filter', 'uses' => '\App\Http\Controllers\BlogsController@filter']);
Route::get('blogs/reset', ['as' => 'blogs.reset', 'uses' => '\App\Http\Controllers\BlogsController@reset']);
Route::get('blogs/rpp-reset', ['as' => 'blogs.rppReset', 'uses' => '\App\Http\Controllers\BlogsController@rppReset']);
Route::post('blogs/{id}/photos', [\App\Http\Controllers\BlogsController::class, 'addPhoto']);

Route::bind('blogs', function ($id) {
    return Blog::whereId($id)->firstOrFail();
});

Route::resource('blogs', \App\Http\Controllers\BlogsController::class);

// MENUS
Route::permanentRedirect('menus/all', '/menus');
Route::match(['get', 'post'], 'menus/filter', ['as' => 'menus.filter', 'uses' => '\App\Http\Controllers\MenusController@filter']);
Route::get('menus/reset', ['as' => 'menus.reset', 'uses' => '\App\Http\Controllers\MenusController@reset']);
Route::get('menus/rpp-reset', ['as' => 'menus.rppReset', 'uses' => '\App\Http\Controllers\MenusController@rppReset']);
Route::bind('menus', function ($id) {
    return Menu::whereId($id)->firstOrFail();
});
Route::resource('menus', \App\Http\Controllers\MenusController::class);
Route::get('menus/{id}/content', [\App\Http\Controllers\MenusController::class, 'content']);

// PERMISSIONS
Route::permanentRedirect('permissions/all', '/permissions');
Route::match(['get', 'post'], 'permissions/filter', ['as' => 'permissions.filter', 'uses' => '\App\Http\Controllers\PermissionsController@filter']);
Route::get('permissions/reset', ['as' => 'permissions.reset', 'uses' => '\App\Http\Controllers\PermissionsController@reset']);
Route::get('permissions/rpp-reset', ['as' => 'permissions.rppReset', 'uses' => '\App\Http\Controllers\PermissionsController@rppReset']);

Route::bind('permissions', function ($id) {
    return Permission::whereId($id)->firstOrFail();
});

Route::resource('permissions', \App\Http\Controllers\PermissionsController::class);

// EntityTypes
Route::permanentRedirect('entity-types/all', '/entity-types');

Route::match(['get', 'post'], 'entity-types/filter', ['as' => 'entity-types.filter', 'uses' => '\App\Http\Controllers\EntityTypesController@filter']);
Route::get('entity-types/reset', ['as' => 'entityTypes.reset', 'uses' => '\App\Http\Controllers\EntityTypesController@reset']);
Route::get('entity-types/rpp-reset', ['as' => 'entityTypes.rppReset', 'uses' => '\App\Http\Controllers\EntityTypesController@rppReset']);

Route::bind('entity-types', function ($id) {
    return EntityType::whereId($id)->firstOrFail();
});

Route::resource('entity-types', \App\Http\Controllers\EntityTypesController::class);
Route::delete('entity-types/{id}', [\App\Http\Controllers\EntityTypesController::class, 'destroy']);

// Roles
Route::match(['get', 'post'], 'roles/filter', ['as' => 'roles.filter', 'uses' => '\App\Http\Controllers\RolesController@filter']);
Route::get('roles/reset', ['as' => 'roles.reset', 'uses' => '\App\Http\Controllers\RolesController@reset']);
Route::get('roles/rpp-reset', ['as' => 'roles.rppReset', 'uses' => '\App\Http\Controllers\RolesController@rppReset']);

Route::bind('roles', function ($id) {
    return Role::whereId($id)->firstOrFail();
});

Route::resource('roles', \App\Http\Controllers\RolesController::class);
Route::delete('roles/{id}', [\App\Http\Controllers\RolesController::class, 'destroy']);

// GROUPS
Route::match(['get', 'post'], 'groups/filter', ['as' => 'groups.filter', 'uses' => '\App\Http\Controllers\GroupsController@filter']);
Route::permanentRedirect('groups/all', '/groups');

Route::get('groups/reset', ['as' => 'groups.reset', 'uses' => '\App\Http\Controllers\GroupsController@reset']);
Route::get('groups/rpp-reset', ['as' => 'groups.rppReset', 'uses' => '\App\Http\Controllers\GroupsController@rppReset']);

Route::bind('groups', function ($id) {
    return Group::whereId($id)->firstOrFail();
});

Route::resource('groups', \App\Http\Controllers\GroupsController::class);

// ENTITIES
Route::match(['get', 'post'], 'entities/following', [\App\Http\Controllers\EntitiesController::class, 'indexFollowing'])->name('entities.following')->middleware('auth');

Route::get('entities/{id}/load-embeds', [\App\Http\Controllers\EntitiesController::class, 'loadEmbeds']);
Route::get('entities/{id}/load-minimal-embeds', [\App\Http\Controllers\EntitiesController::class, 'loadMinimalEmbeds']);
Route::get('entities/{slug}/minimal-embeds', [\App\Http\Controllers\EntitiesController::class, 'loadMinimalEmbedsBySlug']);
Route::get('entities/{slug}/embeds', [\App\Http\Controllers\EntitiesController::class, 'loadEmbedsBySlug']);
Route::post('entities/{id}/photos', [\App\Http\Controllers\EntitiesController::class, 'addPhoto']);

Route::get('entities/type/{type}', [\App\Http\Controllers\EntitiesController::class, 'indexTypes']);

Route::get('entities/role/{role}', [\App\Http\Controllers\EntitiesController::class, 'indexRoles'])->name('entities.role');

Route::match(['get', 'post'], 'entities/filter', ['as' => 'entities.filter', 'uses' => '\App\Http\Controllers\EntitiesController@filter']);
Route::get('entities/apply-filter', ['as' => 'entities.applyFilterFromUrl', 'uses' => '\App\Http\Controllers\EntitiesController@applyFilterFromUrl']);
Route::get('entities/reset', ['as' => 'entities.reset', 'uses' => '\App\Http\Controllers\EntitiesController@reset']);
Route::get('entities/rpp-reset', ['as' => 'entities.rppReset', 'uses' => '\App\Http\Controllers\EntitiesController@rppReset']);

Route::post('entities/quick-store', [\App\Http\Controllers\EntitiesController::class, 'quickStore'])->name('entities.quickStore')->middleware('auth');
Route::get('entities/quick-check', [\App\Http\Controllers\EntitiesController::class, 'quickCheck'])->name('entities.quickCheck')->middleware('auth');

Route::get('entities/tag/{tag}', [\App\Http\Controllers\EntitiesController::class, 'indexTags'])->name('entities.tag');
Route::get('entities/alias/{alias}', [\App\Http\Controllers\EntitiesController::class, 'indexAliases'])->name('entities.alias');

Route::post('entities/{id}/instagram-post', [\App\Http\Controllers\EntitiesController::class, 'postToInstagram'])->name('entities.instagramPost')->middleware('auth');
Route::post('entities/{id}/instagram-story-post', [\App\Http\Controllers\EntitiesController::class, 'postStoryToInstagram'])->name('entities.instagramStoryPost')->middleware('auth');
Route::get('entities/{id}/send-update-summary', [\App\Http\Controllers\EntitiesController::class, 'sendUpdateSummary'])->name('entities.sendUpdateSummary')->middleware('auth');

Route::post('entities/{id}/follow', [
    'as' => 'entities.follow',
    'uses' => '\App\Http\Controllers\EntitiesController@follow',
]);

Route::post('entities/{id}/unfollow', [
    'as' => 'entities.unfollow',
    'uses' => '\App\Http\Controllers\EntitiesController@unfollow',
]);

// ENTITY OWNER DASHBOARD (#2149). Owners and admins only, checked in the controller.
Route::get('entities/{entity}/stats', [\App\Http\Controllers\EntityStatsController::class, 'show'])->name('entities.stats');
Route::get('entities/{entity}/stats/clicks', [\App\Http\Controllers\EntityStatsController::class, 'clicks'])->name('entities.stats.clicks')->middleware('can:show_admin');

// A view of an entity's page, sent by the page (#2584). The throttles of this and the ticket
// clicks have a counter of their own ("count"), so views don't use up another route's allowance.
Route::post('entities/{entity}/view', [\App\Http\Controllers\EntityStatsController::class, 'countView'])->name('entities.view')->middleware('throttle:60,1,count');

// ENTITY CLAIMS (#2148). Auth, verified and grant_entity_ownership are applied in the controller.
Route::get('entities/{entity}/claim', [\App\Http\Controllers\EntityClaimsController::class, 'create'])->name('entities.claim.create');
Route::post('entities/{entity}/claim', [\App\Http\Controllers\EntityClaimsController::class, 'store'])->name('entities.claim.store')->middleware('throttle:10,60');
// Personal claim links from outreach messages: opening one changes nothing, the POST files a pending claim
Route::get('claim/{token}', [\App\Http\Controllers\OutreachClaimController::class, 'show'])
    ->name('outreach.claim.show')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1');
Route::post('claim/{token}', [\App\Http\Controllers\OutreachClaimController::class, 'confirm'])
    ->name('outreach.claim.confirm')->where('token', '[A-Za-z0-9]{40}')->middleware(['auth', 'verified', 'throttle:10,60']);
Route::get('entity-claims', [\App\Http\Controllers\EntityClaimsController::class, 'index'])->name('entity-claims.index');
Route::post('entity-claims/{entityClaim}/withdraw', [\App\Http\Controllers\EntityClaimsController::class, 'withdraw'])->name('entity-claims.withdraw');
Route::post('entity-claims/{entityClaim}/approve', [\App\Http\Controllers\EntityClaimsController::class, 'approve'])->name('entity-claims.approve');
Route::post('entity-claims/{entityClaim}/deny', [\App\Http\Controllers\EntityClaimsController::class, 'deny'])->name('entity-claims.deny');

Route::bind('entities', function ($id) {
    return Entity::whereId($id)->firstOrFail();
});

Route::resource('entities', \App\Http\Controllers\EntitiesController::class);

Route::bind('locations', function ($id) {
    return Location::whereId($id)->firstOrFail();
});

Route::resource('entities.locations', \App\Http\Controllers\LocationsController::class)->except(['index']);

Route::bind('contacts', function ($id) {
    return Contact::whereId($id)->firstOrFail();
});

Route::get('/entities/{entity:slug}/contacts/{contact:id}/create', [\App\Http\Controllers\ContactsController::class, 'create']);
Route::get('/entities/{entity:slug}/contacts/{contact:id}/edit', [\App\Http\Controllers\ContactsController::class, 'edit']);
Route::post('/entities/{entity:slug}/contacts/{contact:id}/update', [\App\Http\Controllers\ContactsController::class, 'update']);
Route::resource('entities.contacts', \App\Http\Controllers\ContactsController::class)->except(['index']);

Route::bind('links', function ($id) {
    return Link::whereId($id)->firstOrFail();
});

Route::resource('entities.links', \App\Http\Controllers\LinksController::class)->except(['index']);

Route::bind('comments', function ($id) {
    return Comment::whereId($id)->firstOrFail();
});

Route::get('/entities/{entity:slug}/comments/{comment:id}/edit', [\App\Http\Controllers\CommentsController::class, 'edit']);
Route::delete('/entities/{entity:slug}/comments/{comment:id}/edit', [\App\Http\Controllers\CommentsController::class, 'destroy']);

Route::resource('entities.comments', \App\Http\Controllers\CommentsController::class)->except(['index'])->middlewareFor('store', 'throttle:content-writes');
Route::resource('events.comments', \App\Http\Controllers\CommentsController::class)->except(['index'])->middlewareFor('store', 'throttle:content-writes');
Route::resource('events.reviews', \App\Http\Controllers\EventReviewsController::class)->middlewareFor('store', 'throttle:content-writes');

// REVIEWS
Route::match(['get', 'post'], 'reviews/filter', ['as' => 'reviews.filter', 'uses' => '\App\Http\Controllers\ReviewsController@filter']);
Route::get('reviews/reset', ['as' => 'reviews.reset', 'uses' => '\App\Http\Controllers\ReviewsController@reset']);
Route::get('reviews/rpp-reset', ['as' => 'reviews.rppReset', 'uses' => '\App\Http\Controllers\ReviewsController@rppReset']);
// reviews are created, updated and deleted through events.reviews; /reviews only lists, shows and links to the edit form
Route::resource('reviews', \App\Http\Controllers\ReviewsController::class)->only(['index', 'show', 'edit']);

// SERIES
Route::get('series/{id}/load-embeds', [\App\Http\Controllers\SeriesController::class, 'loadEmbeds']);
Route::get('series/{id}/load-minimal-embeds', [\App\Http\Controllers\SeriesController::class, 'loadMinimalEmbeds']);
Route::get('series/{slug}/minimal-embeds', [\App\Http\Controllers\SeriesController::class, 'loadMinimalEmbedsBySlug']);
Route::get('series/{slug}/embeds', [\App\Http\Controllers\SeriesController::class, 'loadEmbedsBySlug']);
Route::match(['get', 'post'], 'series/following', [\App\Http\Controllers\SeriesController::class, 'indexFollowing'])->name('series.following')->middleware('auth');

Route::get('series/createOccurrence', [
    'as' => 'series.createOccurrence',
    'uses' => '\App\Http\Controllers\SeriesController@createOccurrence',
]);

Route::get('series/tag/{tag}', [\App\Http\Controllers\SeriesController::class, 'indexTags'])->name('series.tag');
Route::get('series/related-to/{slug}', [\App\Http\Controllers\SeriesController::class, 'indexRelatedTo']);
Route::get('series/week', [\App\Http\Controllers\SeriesController::class, 'indexWeek']);
Route::get('series/cancelled', [\App\Http\Controllers\SeriesController::class, 'indexCancelled'])->name('series.cancelled');
Route::post('series/{id}/photos', [\App\Http\Controllers\SeriesController::class, 'addPhoto']);
Route::get(
    'series/export',
    [
        'as' => 'series.export',
        'uses' => '\App\Http\Controllers\SeriesController@export',
    ]
);
Route::match(['get', 'post'], 'series/filter', ['as' => 'series.filter', 'uses' => '\App\Http\Controllers\SeriesController@filter']);
Route::get('series/apply-filter', ['as' => 'series.applyFilterFromUrl', 'uses' => '\App\Http\Controllers\SeriesController@applyFilterFromUrl']);
Route::get('series/reset', ['as' => 'series.reset', 'uses' => '\App\Http\Controllers\SeriesController@reset']);
Route::get('series/rpp-reset', ['as' => 'series.rppReset', 'uses' => '\App\Http\Controllers\SeriesController@rppReset']);

Route::post('series/{id}/follow', [
    'as' => 'series.follow',
    'uses' => '\App\Http\Controllers\SeriesController@follow',
]);

Route::post('series/{id}/unfollow', [
    'as' => 'series.unfollow',
    'uses' => '\App\Http\Controllers\SeriesController@unfollow',
]);


Route::resource('series', \App\Http\Controllers\SeriesController::class);

// {series} (no explicit :slug binding field) so route() generation with a model
// uses Series::getRouteKey(), which lower-cases the slug; resolveRouteBinding
// still accepts ids and slugs either way.
Route::get('series/{series}', [\App\Http\Controllers\SeriesController::class, 'show'])->name('series.show');


Route::get('tags/create', [\App\Http\Controllers\TagsController::class, 'create'])->name('tags.create');
Route::get('tags/{tag}', [\App\Http\Controllers\TagsController::class, 'show'])->name('tags.show');
Route::get('tags/{tag}/edit', [\App\Http\Controllers\TagsController::class, 'edit'])->name('tags.edit');

Route::post('tags/{id}/follow', [
    'as' => 'tags.follow',
    'uses' => '\App\Http\Controllers\TagsController@follow',
]);

Route::post('tags/{id}/unfollow', [
    'as' => 'tags.unfollow',
    'uses' => '\App\Http\Controllers\TagsController@unfollow',
]);

// POST a tag's upcoming events to Instagram (#2287); admin only, checked in the controller
Route::post('tags/{tag}/instagram-post', [\App\Http\Controllers\EventInstagramController::class, 'postTagToInstagram'])->name('tags.instagramPost')->middleware('auth');
Route::post('tags/{tag}/instagram-stories', [\App\Http\Controllers\EventInstagramController::class, 'postTagStoriesToInstagram'])->name('tags.instagramStories')->middleware('auth');
Route::resource('tags', \App\Http\Controllers\TagsController::class);

// Add the route for rss
Route::get('rss', [\App\Http\Controllers\EventsController::class, 'rss']);
Route::get('rss/tag/{tag}', [\App\Http\Controllers\EventsController::class, 'rssTags']);

// Semantic alternate routes for entities by role
// These routes provide cleaner URLs for common entity types
// Index routes: /venue, /artist, /dj, etc. - lists entities by role
Route::get('venue', [\App\Http\Controllers\EntitiesController::class, 'indexRoles'])->defaults('role', 'venue')->name('venue.index');
Route::get('artist', [\App\Http\Controllers\EntitiesController::class, 'indexRoles'])->defaults('role', 'artist')->name('artist.index');
Route::get('dj', [\App\Http\Controllers\EntitiesController::class, 'indexRoles'])->defaults('role', 'dj')->name('dj.index');
Route::get('producer', [\App\Http\Controllers\EntitiesController::class, 'indexRoles'])->defaults('role', 'producer')->name('producer.index');
Route::get('promoter', [\App\Http\Controllers\EntitiesController::class, 'indexRoles'])->defaults('role', 'promoter')->name('promoter.index');
Route::get('shop', [\App\Http\Controllers\EntitiesController::class, 'indexRoles'])->defaults('role', 'shop')->name('shop.index');
Route::get('band', [\App\Http\Controllers\EntitiesController::class, 'indexRoles'])->defaults('role', 'band')->name('band.index');
Route::get('visualist', [\App\Http\Controllers\EntitiesController::class, 'indexRoles'])->defaults('role', 'visualist')->name('visualist.index');

// Detail routes: /venue/{slug}, /artist/{slug}, etc. - shows specific entity
Route::get('venue/{slug}', [\App\Http\Controllers\EntitiesController::class, 'showByRoleAndSlug'])->defaults('role', 'venue')->name('venue.show');
Route::get('artist/{slug}', [\App\Http\Controllers\EntitiesController::class, 'showByRoleAndSlug'])->defaults('role', 'artist')->name('artist.show');
Route::get('dj/{slug}', [\App\Http\Controllers\EntitiesController::class, 'showByRoleAndSlug'])->defaults('role', 'dj')->name('dj.show');
Route::get('producer/{slug}', [\App\Http\Controllers\EntitiesController::class, 'showByRoleAndSlug'])->defaults('role', 'producer')->name('producer.show');
Route::get('promoter/{slug}', [\App\Http\Controllers\EntitiesController::class, 'showByRoleAndSlug'])->defaults('role', 'promoter')->name('promoter.show');
Route::get('shop/{slug}', [\App\Http\Controllers\EntitiesController::class, 'showByRoleAndSlug'])->defaults('role', 'shop')->name('shop.show');
Route::get('band/{slug}', [\App\Http\Controllers\EntitiesController::class, 'showByRoleAndSlug'])->defaults('role', 'band')->name('band.show');
Route::get('visualist/{slug}', [\App\Http\Controllers\EntitiesController::class, 'showByRoleAndSlug'])->defaults('role', 'visualist')->name('visualist.show');

// Ticket links of events and series: GET redirects, POST counts a click made on a page (#2584)
Route::get('go/evt-{id}', [\App\Http\Controllers\ClickTrackController::class, 'redirectEvent'])->name('clicktrack.event')->where('id', '[0-9]+');
Route::get('go/ser-{id}', [\App\Http\Controllers\ClickTrackController::class, 'redirectSeries'])->name('clicktrack.series')->where('id', '[0-9]+');
Route::post('go/evt-{id}', [\App\Http\Controllers\ClickTrackController::class, 'countEvent'])->name('clicktrack.event.count')->where('id', '[0-9]+')->middleware('throttle:60,1,count');
Route::post('go/ser-{id}', [\App\Http\Controllers\ClickTrackController::class, 'countSeries'])->name('clicktrack.series.count')->where('id', '[0-9]+')->middleware('throttle:60,1,count');

// CSP violation reports from browsers (report-only policy, #2166); no session or CSRF token
Route::post('csp-report', \App\Http\Controllers\CspReportController::class)->name('csp.report')->middleware('throttle:60,1');

// Logged-out unsubscribe and email preferences (#2103). The signature is the credential;
// links don't expire. The POSTs on email/unsubscribe/* are RFC 8058 one-click requests from
// mail clients and are CSRF-exempt; the preference form POST is not.
Route::middleware(['signed', 'throttle:30,1'])->controller(\App\Http\Controllers\EmailPreferencesController::class)->group(function () {
    Route::get('email/preferences/{id}', 'edit')->name('email.preferences')->whereNumber('id');
    Route::post('email/preferences/{id}', 'update')->name('email.preferences.update')->whereNumber('id');
    // the resume link in the "digests paused" notice (#2083)
    Route::get('email/digests/resume/{id}', 'resumeDigests')->name('email.digests.resume')->whereNumber('id');
    Route::get('email/unsubscribe/contact', 'unsubscribeContact')->name('email.unsubscribe.contact');
    Route::post('email/unsubscribe/contact', 'oneClickContact')->name('email.unsubscribe.contact.one-click');
    Route::get('email/unsubscribe/{id}/{list}', 'unsubscribe')->name('email.unsubscribe')->whereNumber('id');
    Route::post('email/unsubscribe/{id}/{list}', 'oneClick')->name('email.unsubscribe.one-click')->whereNumber('id');
});

// Site links in members' emails go through here so a click counts as activity for the
// digest gate (#2083); checks its own signature, so a mangled link still redirects
Route::get('email/click/{id}', \App\Http\Controllers\EmailClickController::class)->name('email.click')->whereNumber('id')->middleware('throttle:120,1');

// SES bounce and complaint notifications, delivered by SNS (#2103); verified by SNS signature
Route::post('webhooks/ses', \App\Http\Controllers\SesWebhookController::class)->name('webhooks.ses')->middleware('throttle:120,1');

// Short URLs – create a short URL and resolve it
Route::post('short-url', [\App\Http\Controllers\ShortUrlController::class, 'shorten'])->name('short-url.shorten')->middleware('throttle:30,1');
Route::get('s/{code}', [\App\Http\Controllers\ShortUrlController::class, 'redirect'])->name('short-url.redirect')->where('code', '[a-zA-Z0-9]+');
