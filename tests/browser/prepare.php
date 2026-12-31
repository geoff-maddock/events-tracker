<?php

/*
 * An empty testing database with the browser tests' own data in it (#2623).
 * Goes through the same check as PHPUnit, which refuses to wipe a live database.
 */

use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\CreatesApplication;
use Tests\Support\BrowserSeeder;

require __DIR__.'/../../vendor/autoload.php';

$app = (new class () {
    use CreatesApplication;
})->createApplication();

$artisan = $app->make(Kernel::class);
$output = new ConsoleOutput(ConsoleOutput::VERBOSITY_QUIET);

foreach ([['migrate:fresh', ['--seed' => true]], ['db:seed', ['--class' => BrowserSeeder::class]]] as [$command, $options]) {
    if ($artisan->call($command, $options, $output) !== 0) {
        fwrite(STDERR, "{$command} failed".PHP_EOL);
        exit(1);
    }
}
