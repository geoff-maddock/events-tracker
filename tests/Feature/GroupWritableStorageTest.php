<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * www-data and the deploying user both write to the file cache. A folder only
 * its maker could write made pages fail (Sentry EVENTREPO-ZY and -YZ).
 */
class GroupWritableStorageTest extends TestCase
{
    public function test_the_file_cache_makes_folders_and_files_the_group_can_write(): void
    {
        $root = sys_get_temp_dir().'/cache-'.uniqid();
        $before = umask(0022);

        try {
            // booting the app is what sets the umask, whatever the shell had
            $this->refreshApplication();
            config(['cache.stores.file.path' => $root]);

            Cache::store('file')->put('key', 'value', 60);

            $paths = glob($root.'/{*,*/*,*/*/*}', GLOB_BRACE) ?: [];
            $this->assertCount(3, $paths, 'Expected two folders and the cache file.');
            foreach ($paths as $path) {
                $this->assertSame(0020, fileperms($path) & 0020, $path.' is not group-writable.');
            }
        } finally {
            umask($before);
            (new Filesystem())->deleteDirectory($root);
        }
    }
}
