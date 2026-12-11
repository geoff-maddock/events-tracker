<?php

namespace Tests\Unit\Services\Outreach;

use App\Services\Outreach\JunkEmailFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class JunkEmailFilterTest extends TestCase
{
    /**
     * @return array<string, array{string, ?string}>
     */
    public static function addresses(): array
    {
        return [
            'noreply local part' => ['noreply@band.test', 'local_part'],
            'mixed case, hyphenated' => ['No-Reply@band.test', 'local_part'],
            'plus tag removed' => ['postmaster+x@band.test', 'local_part'],
            'platform domain' => ['support@bandcamp.com', 'domain'],
            'subdomain of junk domain' => ['a@sentry.wixpress.com', 'domain'],
            'google is junk' => ['a@google.com', 'domain'],
            'gmail is not' => ['band@gmail.com', null],
            'googlemail is not' => ['band@googlemail.com', null],
            'notbandcamp is not' => ['a@notbandcamp.com', null],
            'asset name' => ['logo@2x.png', 'asset'],
            'asset upper case' => ['logo@2x.PNG', 'asset'],
            'hex tracking id' => ['0123456789abcdef0123@x.test', 'hash'],
            'not an email' => ['not-an-email', 'invalid'],
            'too long' => [str_repeat('a', 250).'@band.test', 'invalid'],
            'surrounding space and case' => ["  Booking@Spirit-Hall.test \n", null],
            'good address' => ['booking@spirit-hall.test', null],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function reason_classifies_addresses(string $email, ?string $expected): void
    {
        $this->assertSame($expected, (new JunkEmailFilter)->reason($email));
    }

    #[Test]
    public function skipped_hosts_match_subdomains_and_www(): void
    {
        $filter = new JunkEmailFilter;

        $this->assertTrue($filter->isSkippedHost('www.instagram.com'));
        $this->assertTrue($filter->isSkippedHost('m.facebook.com'));
        $this->assertTrue($filter->isSkippedHost('Instagram.com.'));
        $this->assertTrue($filter->isSkippedHost('music.apple.com'));
        $this->assertTrue($filter->isSkippedHost('www.discogs.com'));
        $this->assertTrue($filter->isSkippedHost('legacy.reverbnation.com'));
        $this->assertTrue($filter->isSkippedHost('web.archive.org'));
        $this->assertFalse($filter->isSkippedHost('spirit-hall.test'));
        $this->assertFalse($filter->isSkippedHost('myinstagram.com'));
        $this->assertFalse($filter->isSkippedHost('apple.com'));
    }

    #[Test]
    public function lists_can_be_injected(): void
    {
        $filter = new JunkEmailFilter(['info'], ['bad.test'], ['png'], ['skip.test']);

        $this->assertSame('local_part', $filter->reason('info@band.test'));
        $this->assertSame('domain', $filter->reason('a@x.bad.test'));
        $this->assertTrue($filter->isSkippedHost('www.skip.test'));
        $this->assertFalse($filter->isSkippedHost('instagram.com'));
    }
}
