#!/bin/sh
# Rebuilds the testing database and serves the site for the browser tests (#2623).
# playwright.config.mjs runs this and sets its environment.
set -eu
cd "$(dirname "$0")/../.."

# sessions, cache, logs and compiled views of their own, so a dev site's are left alone
LARAVEL_STORAGE_PATH="$PWD/storage/browser-tests/storage"
export LARAVEL_STORAGE_PATH
rm -rf storage/browser-tests/storage
for dir in app/public framework/cache/data framework/sessions framework/views logs; do
    mkdir -p "$LARAVEL_STORAGE_PATH/$dir"
done

php tests/browser/prepare.php

export PHP_CLI_SERVER_WORKERS=4
# the framework's router script takes the folder it is started in for the public one; it
# logs every request, which would bury the test results
cd public
exec php -d variables_order=EGPCS -S "127.0.0.1:$BROWSER_TEST_PORT" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php 2> ../storage/browser-tests/server.log
