<?php

namespace Tests\Unit;

use App\Services\Utm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UtmTest extends TestCase
{
    private const DIGEST = 'utm_source=email&utm_medium=email&utm_campaign=digest';

    #[DataProvider('links')]
    public function test_a_link_gets_its_campaign_tags(string $url, string $expected): void
    {
        $this->assertSame($expected, Utm::email($url, Utm::DIGEST));
    }

    public static function links(): array
    {
        return [
            'plain' => ['https://site.test/events/x', 'https://site.test/events/x?'.self::DIGEST],
            'with a query' => ['https://site.test/events?view=posters', 'https://site.test/events?view=posters&'.self::DIGEST],
            'with a fragment' => ['https://site.test/help#follow', 'https://site.test/help?'.self::DIGEST.'#follow'],
            'already tagged' => ['https://site.test/?utm_source=ig', 'https://site.test/?utm_source=ig'],
        ];
    }

    public function test_each_channel_names_itself(): void
    {
        $this->assertSame('https://a.test/x?utm_source=instagram&utm_medium=social&utm_campaign=autopost', Utm::instagram('https://a.test/x'));
        $this->assertSame('https://a.test/x?utm_source=discord&utm_medium=social&utm_campaign=reminder', Utm::discord('https://a.test/x', Utm::REMINDER));
        $this->assertSame('https://a.test/x?utm_source=discord', Utm::discordSource('https://a.test/x'));
    }
}
