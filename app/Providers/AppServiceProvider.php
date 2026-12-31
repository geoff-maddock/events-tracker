<?php

namespace App\Providers;

use App\Auth\RememberMeSessionGuard;
use App\Models\Blog;
use App\Models\Entity;
use App\Models\Event;
use App\Models\Post;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Thread;
use App\Models\User;
use App\Services\SessionStore\ListParameterSessionStore;
use App\Services\SessionStore\ListParameterStore;
use App\Services\Storage\SpacesAdapter;
use Illuminate\Session\Store;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;
use Symfony\Component\HttpFoundation\Session\SessionInterface;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Upper bound for the resolved pagination page number.
     *
     * When rendering pagination links Laravel builds a range() of page URLs;
     * a crafted `?page=<huge>` (e.g. page=792390418) makes that range()
     * allocate gigabytes and exhaust the request's memory limit before any
     * output is produced (EVENTREPO-WB). Clamp the page to a value far beyond
     * any real list depth. Mirrors the MAX_LIMIT page-size clamp in
     * ListQueryParameters, which hardened the sibling `?limit=<huge>` vector.
     */
    public const MAX_PAGE = 100000;

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Clamp the resolved pagination page so a hostile ?page value can't
        // blow up range()/URL generation. Replicates Laravel's default
        // resolver (valid int >= 1, else 1) and adds the upper bound.
        Paginator::currentPageResolver(function (string $pageName = 'page') {
            $page = request()->input($pageName);

            if (filter_var($page, FILTER_VALIDATE_INT) !== false && (int) $page >= 1) {
                return min((int) $page, self::MAX_PAGE);
            }

            return 1;
        });

        Auth::extend('session-1yr', function ($app, $name, array $config) {
            $guard = new RememberMeSessionGuard(
                $name,
                Auth::createUserProvider($config['provider']),
                $app['session.store'],
                $app['request']
            );

            $guard->setCookieJar($app['cookie']);
            $guard->setDispatcher($app['events']);
            $guard->setRequest($app->refresh('request', $guard, 'setRequest'));

            return $guard;
        });

        // Aliases must match the object_type/commentable_type strings the
        // controllers write, which are ALWAYS singular ('tag', 'event',
        // 'series', ...). The old plural 'tags'/'events' entries matched
        // nothing, so Tag::follows() (tags/popular follow counts) and
        // morphTo resolution for event rows silently returned empty.
        Relation::morphMap([
            'blog' => Blog::class,
            'entity' => Entity::class,
            'event' => Event::class,
            'post' => Post::class,
            'series' => Series::class,
            'tag' => Tag::class,
            'thread' => Thread::class,
        ]);

        // SQL LOGGING
        // disable logging of queries unless in local/development
        // if ($this->app->environment('local', 'development')) {
        //     DB::listen(function ($query) {
        //         Log::channel('sql')->debug($query->sql, [
        //             'bindings'    => $query->bindings,
        //             'time_ms'     => $query->time,
        //             'connection'  => $query->connectionName,
        //         ]);
        //     });
        // }

        // get the user, set the theme and pass to the view
        View::composer('*', function ($view) {
            if (Auth::check() && Auth::user()->profile && Auth::user()->profile->default_theme) {
                // use the set theme if the user has one
                $theme = Auth::user()->profile->default_theme;
            } else {
                $theme = config('app.default_theme');
            }
            $view->with('theme', $theme);
        });
    }

    /**
     * Register any application services.
     *
     * This service provider is a great spot to register your various container
     * bindings with the application. As you can see, we are registering our
     * "Registrar" implementation here. You can add your own bindings too!
     *
     * @return void
     */
    public function register()
    {
        // the "spaces" driver: Laravel's own s3 disk, with URLs built by SpacesAdapter.
        // Registered here, not in boot(), so the disk works from any provider's boot().
        $this->callAfterResolving('filesystem', function ($filesystem) {
            $filesystem->extend('spaces', function ($app, array $config) use ($filesystem) {
                $s3 = $filesystem->createS3Driver($config);

                return new SpacesAdapter($s3->getDriver(), $s3->getAdapter(), $s3->getConfig(), $s3->getClient());
            });
        });

        $this->app->bind(
            'Illuminate\Contracts\Auth\Registrar',
            'App\Services\Registrar'
        );

        // First frame only: every image we write is a still, and taking an
        // animated GIF apart frame by frame can outlast the request.
        $this->app->singleton(ImageManager::class, fn () => new ImageManager(new GdDriver(), decodeAnimation: false));

        if ($this->app->environment('local', 'testing')) {
        }

        $this->app->bind(SessionInterface::class, Store::class);
        $this->app->bind(ListParameterStore::class, ListParameterSessionStore::class);

        // make sure there is only one instance of the param session store
        $this->app->singleton(ListParameterSessionStore::class, function ($app) {
            return new ListParameterSessionStore($app->make(Store::class));
        });
    }
}
