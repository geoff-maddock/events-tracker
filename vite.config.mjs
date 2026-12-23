import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/tailwind.css',
                'resources/assets/js/app.js',
                // the Wrapped story viewer, a page of its own (#2507)
                'resources/css/wrapped.css',
                'resources/assets/js/wrapped.js',
                // event posters: save or share the poster as a picture
                'resources/assets/js/posters.js',
                // trial of a player that survives page changes (#2607)
                'resources/assets/js/player-trial.js',
            ],
            refresh: true,
        }),
    ],
    build: {
        // no public .map files: nothing consumes them, and they publish the
        // unminified source next to the bundle (#2175)
        sourcemap: false,
    },
});
