<?php

namespace Tests\Unit\Services\Outreach;

use App\Services\Outreach\CappedSink;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The byte cap of PageFetcher: curl stops a transfer when the sink takes
 * fewer bytes than it was given.
 */
class CappedSinkTest extends TestCase
{
    #[Test]
    public function a_write_under_the_cap_passes_through(): void
    {
        $sink = new CappedSink(10);

        $this->assertSame(4, $sink->write('abcd'));
        $this->assertSame(6, $sink->write('efghij'));
        $this->assertFalse($sink->overflowed());
        $this->assertSame('abcdefghij', $sink->contents());
    }

    #[Test]
    public function a_write_past_the_cap_is_short_and_keeps_exactly_the_cap(): void
    {
        $sink = new CappedSink(10);

        $this->assertSame(6, $sink->write('abcdef'));
        $this->assertLessThan(8, $sink->write('ghijklmn'));
        $this->assertTrue($sink->overflowed());
        $this->assertSame('abcdefghij', $sink->contents());

        // nothing more is kept once the cap is reached
        $this->assertLessThan(1, $sink->write('z'));
        $this->assertSame('abcdefghij', $sink->contents());
    }
}
