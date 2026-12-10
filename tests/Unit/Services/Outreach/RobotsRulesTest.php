<?php

namespace Tests\Unit\Services\Outreach;

use App\Services\Outreach\RobotsRules;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RobotsRulesTest extends TestCase
{
    #[Test]
    public function disallow_all(): void
    {
        $rules = RobotsRules::parse("User-agent: *\nDisallow: /\n");

        $this->assertFalse($rules->allows('/'));
        $this->assertFalse($rules->allows('/contact'));
        $this->assertFalse($rules->allows('/about?x=1'));
    }

    #[Test]
    public function empty_disallow_allows(): void
    {
        $rules = RobotsRules::parse("User-agent: *\nDisallow:\n");

        $this->assertTrue($rules->allows('/'));
        $this->assertTrue($rules->allows('/contact'));
    }

    #[Test]
    public function own_agent_group_beats_star(): void
    {
        $body = <<<'TXT'
            # everyone else stays out
            User-agent: *
            Disallow: /

            User-agent: Googlebot
            User-agent: arcanecitybot
            Disallow: /private
            TXT;

        $rules = RobotsRules::parse($body);

        $this->assertTrue($rules->allows('/contact'));
        $this->assertFalse($rules->allows('/private/page'));

        // a group for another agent alone does not apply to us
        $other = RobotsRules::parse("User-agent: Googlebot\nDisallow: /\n");
        $this->assertTrue($other->allows('/contact'));

        // the version suffix in the group name is ignored
        $versioned = RobotsRules::parse("User-agent: *\nDisallow: /\n\nUser-agent: ArcaneCityBot/1.0\nAllow: /\n");
        $this->assertTrue($versioned->allows('/contact'));
    }

    #[Test]
    public function a_group_applies_only_when_it_names_our_whole_product_token(): void
    {
        // RFC 9309: the product token is matched whole, case-insensitively, not as a prefix
        foreach (['a', 'Arcane', 'ArcaneCity', 'ArcaneCityBotX'] as $token) {
            $rules = RobotsRules::parse("User-agent: *\nAllow: /\n\nUser-agent: {$token}\nDisallow: /\n");
            $this->assertTrue($rules->allows('/contact'), "User-agent: {$token} must not apply to us");
        }

        foreach (['arcanecitybot', 'ArcaneCityBot', 'ArcaneCityBot/1.0', 'ARCANECITYBOT/2'] as $token) {
            $rules = RobotsRules::parse("User-agent: *\nAllow: /\n\nUser-agent: {$token}\nDisallow: /\n");
            $this->assertFalse($rules->allows('/contact'), "User-agent: {$token} must apply to us");
        }
    }

    #[Test]
    public function the_product_token_is_the_user_agent_before_the_slash(): void
    {
        $this->assertSame('ArcaneCityBot', RobotsRules::productToken('ArcaneCityBot/1.0 (+https://arcane.city/about)'));
        $this->assertSame('OtherBot', RobotsRules::productToken(' OtherBot '));
    }

    #[Test]
    public function longest_match_wins(): void
    {
        $body = "User-agent: *\nDisallow: /shop\nAllow: /shop/contact\nDisallow: /a\nAllow: /a\n";
        $rules = RobotsRules::parse($body);

        $this->assertFalse($rules->allows('/shop/cart'));
        $this->assertTrue($rules->allows('/shop/contact'));
        $this->assertTrue($rules->allows('/shop/contact/form'));
        // equal length: Allow beats Disallow
        $this->assertTrue($rules->allows('/a/b'));
        $this->assertTrue($rules->allows('/other'));
    }

    #[Test]
    public function wildcard_and_end_anchor(): void
    {
        $body = "User-agent: *\nDisallow: /*.php$\nDisallow: /*?session=\nDisallow: /private*/data\n";
        $rules = RobotsRules::parse($body);

        $this->assertFalse($rules->allows('/index.php'));
        $this->assertTrue($rules->allows('/index.php?page=2'));
        $this->assertTrue($rules->allows('/index.phpx'));
        $this->assertFalse($rules->allows('/list?session=abc'));
        $this->assertFalse($rules->allows('/private-area/data'));
        $this->assertTrue($rules->allows('/private-area/other'));
        // percent-encoding is compared decoded (except %2F)
        $this->assertFalse(RobotsRules::parse("User-agent: *\nDisallow: /caf%C3%A9\n")->allows('/café'));
        $this->assertFalse(RobotsRules::parse("User-agent: *\nDisallow: /café\n")->allows('/caf%c3%a9/menu'));
    }

    #[Test]
    public function crawl_delay_is_read(): void
    {
        $this->assertSame(5.0, RobotsRules::parse("User-agent: *\nCrawl-delay: 5\nDisallow:\n")->crawlDelay());
        $this->assertSame(2.5, RobotsRules::parse("User-agent: ArcaneCityBot\nCrawl-delay: 2.5\n\nUser-agent: *\nCrawl-delay: 30\n")->crawlDelay());
        $this->assertNull(RobotsRules::parse("User-agent: *\nDisallow: /x\n")->crawlDelay());
        $this->assertNull(RobotsRules::parse("User-agent: *\nCrawl-delay: soon\n")->crawlDelay());
    }

    #[Test]
    public function garbage_body_allows_everything(): void
    {
        $html = '<!doctype html><html><body><h1>Not found</h1><p>Disallow: everything</p></body></html>';

        foreach (['', $html, "\x00\xff\xfe binary", "Disallow: /\n"] as $body) {
            $rules = RobotsRules::parse($body);
            $this->assertTrue($rules->allows('/'), 'Body: '.substr($body, 0, 20));
            $this->assertTrue($rules->allows('/contact'));
            $this->assertNull($rules->crawlDelay());
        }
    }

    #[Test]
    public function a_leading_byte_order_mark_is_ignored(): void
    {
        $rules = RobotsRules::parse("\xEF\xBB\xBFUser-agent: *\r\nDisallow: /\r\n");

        $this->assertFalse($rules->allows('/'));
        $this->assertFalse($rules->allows('/contact'));
    }

    #[Test]
    public function round_trips_through_an_array_for_the_cache(): void
    {
        $rules = RobotsRules::parse("User-agent: *\nCrawl-delay: 3\nDisallow: /private\n");
        $copy = RobotsRules::fromArray($rules->toArray());

        $this->assertFalse($copy->allows('/private/x'));
        $this->assertTrue($copy->allows('/public'));
        $this->assertSame(3.0, $copy->crawlDelay());
    }
}
