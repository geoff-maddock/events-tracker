<?php

namespace Tests\Unit\Services\Outreach;

use App\Services\Outreach\CacheWriteCheck;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CacheWriteCheckTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/cache-write-check-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/ab/cd', 0777, true);
        mkdir($this->dir.'/ef/01', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (['/ef/01', '/ef', '/ab/cd', '/ab', ''] as $sub) {
            @chmod($this->dir.$sub, 0777);
        }
        foreach (['/ef/01', '/ef', '/ab/cd', '/ab', ''] as $sub) {
            @rmdir($this->dir.$sub);
        }
        parent::tearDown();
    }

    #[Test]
    public function a_writable_file_cache_passes(): void
    {
        $this->assertNull((new CacheWriteCheck('file', $this->dir))->unwritableFolder());
    }

    #[Test]
    public function it_names_a_second_level_folder_this_process_cannot_write(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write any folder');
        }
        chmod($this->dir.'/ef/01', 0555);

        $this->assertSame($this->dir.'/ef/01', (new CacheWriteCheck('file', $this->dir))->unwritableFolder());
    }

    #[Test]
    public function other_cache_drivers_are_not_checked(): void
    {
        chmod($this->dir.'/ef/01', 0555);

        $this->assertNull((new CacheWriteCheck('array', $this->dir))->unwritableFolder());
        $this->assertNull((new CacheWriteCheck('file', $this->dir.'/missing'))->unwritableFolder());
    }
}
