<?php

namespace Tests\Unit\Services\Outreach;

use App\Services\Outreach\EmailExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EmailExtractorTest extends TestCase
{
    private function fixture(string $name): string
    {
        return file_get_contents(__DIR__.'/../../../Fixtures/outreach/'.$name.'.html');
    }

    /**
     * @return array<string, array{email: string, found_via: string, snippet: string}>
     */
    private function byEmail(string $html): array
    {
        $out = [];
        foreach ((new EmailExtractor)->extract($html) as $row) {
            $out[$row['email']] = $row;
        }

        return $out;
    }

    #[Test]
    public function finds_mailto_and_strips_query(): void
    {
        $found = $this->byEmail('<a href="mailto:a@b.test?subject=x">Write us</a>');

        $this->assertSame(['a@b.test'], array_keys($found));
        $this->assertSame('mailto', $found['a@b.test']['found_via']);
        $this->assertStringContainsString('Write us', $found['a@b.test']['snippet']);
    }

    #[Test]
    public function mailto_percent_decodes_and_splits_recipients(): void
    {
        $found = $this->byEmail('<a href="mailto:one%40b.test,two@b.test?cc=z@b.test">x</a>');

        $this->assertSame(['one@b.test', 'two@b.test'], array_keys($found));
    }

    #[Test]
    public function finds_jsonld_email(): void
    {
        $found = $this->byEmail($this->fixture('own-site'));

        $this->assertArrayHasKey('press@spirit-hall.test', $found);
        $this->assertSame('jsonld', $found['press@spirit-hall.test']['found_via']);
    }

    #[Test]
    public function invalid_jsonld_is_ignored(): void
    {
        $this->assertSame([], (new EmailExtractor)->extract('<script type="application/ld+json">{nope</script>'));
    }

    #[Test]
    public function decodes_cfemail(): void
    {
        $found = $this->byEmail($this->fixture('cfemail'));

        $this->assertSame(['booking@cf-hall.test'], array_keys($found));
        $this->assertSame('cfemail', $found['booking@cf-hall.test']['found_via']);
        $this->assertStringContainsString('for bookings', $found['booking@cf-hall.test']['snippet']);
    }

    #[Test]
    public function finds_text_address(): void
    {
        $found = $this->byEmail($this->fixture('bandcamp'));

        $this->assertSame(['moths@moth-parade.test'], array_keys($found));
        $this->assertSame('text', $found['moths@moth-parade.test']['found_via']);
        $this->assertStringContainsString('Booking and press', $found['moths@moth-parade.test']['snippet']);
    }

    #[Test]
    public function finds_at_dot_obfuscation(): void
    {
        $found = $this->byEmail('<p>booking [at] spirit-hall [dot] test</p><p>door (AT) spirit-hall dot test</p>');

        $this->assertSame('obfuscated', $found['booking@spirit-hall.test']['found_via']);
        $this->assertSame('obfuscated', $found['door@spirit-hall.test']['found_via']);
    }

    #[Test]
    public function bare_word_at_with_word_dots_is_an_address(): void
    {
        $found = $this->byEmail('<p>booking at spirit-hall dot test</p>');

        $this->assertSame('obfuscated', $found['booking@spirit-hall.test']['found_via']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function proseProvider(): array
    {
        return [
            'dot com' => ['Meet at the bar dot com for drinks.'],
            'look at the dot com' => ['look at the dot com'],
            'url path' => ['Find us at instagram.com/moth'],
            'two sentences' => ['streaming at bandcamp.com. Tickets at eventbrite.com'],
            'www host' => ['show at www.spirit-hall.test'],
            'follow us' => ['Follow us at Spirit-Hall.test'],
            'email us' => ['email us at foo.test'],
        ];
    }

    #[Test]
    #[DataProvider('proseProvider')]
    public function plain_word_prose_is_not_an_address(string $prose): void
    {
        $this->assertSame([], (new EmailExtractor)->extract('<p>'.$prose.'</p>'));
    }

    #[Test]
    public function ignores_script_and_style(): void
    {
        $found = $this->byEmail($this->fixture('own-site'));

        $this->assertArrayNotHasKey('style@hidden.test', $found);
        $this->assertArrayNotHasKey('script@hidden.test', $found);
    }

    #[Test]
    public function same_address_in_two_cases_and_with_trailing_dot_is_one_result(): void
    {
        $rows = (new EmailExtractor)->extract('<p>Mail Hello@Spirit-Hall.test.</p><p>or hello@spirit-hall.test, ok</p>');

        $this->assertCount(1, $rows);
        $this->assertSame('hello@spirit-hall.test', $rows[0]['email']);
    }

    #[Test]
    public function mailto_beats_text_for_found_via(): void
    {
        $found = $this->byEmail($this->fixture('own-site'));

        $this->assertSame('mailto', $found['booking@spirit-hall.test']['found_via']);
        $this->assertSame('text', $found['manager@spirit-hall.test']['found_via']);
    }

    #[Test]
    public function file_names_are_returned_unfiltered(): void
    {
        $found = $this->byEmail($this->fixture('image-names'));

        $this->assertArrayHasKey('logo@2x.png', $found);
        $this->assertArrayHasKey('hello@spirit-hall.test', $found);
    }

    #[Test]
    public function snippet_is_capped_collapsed_and_multibyte_safe(): void
    {
        $filler = str_repeat("é\n  ü ", 200);
        $rows = (new EmailExtractor)->extract("<p>$filler hi@spirit-hall.test $filler</p>");

        $snippet = $rows[0]['snippet'];
        $this->assertLessThanOrEqual(200, mb_strlen($snippet));
        $this->assertStringContainsString('hi@spirit-hall.test', $snippet);
        $this->assertTrue(mb_check_encoding($snippet, 'UTF-8'));
        $this->assertDoesNotMatchRegularExpression('/\s{2}|\n/', $snippet);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function largePages(): array
    {
        $size = 500 * 1024;

        return [
            'repeated address' => [str_repeat('ab@cd.ef ', intdiv($size, 9))],
            'distinct addresses' => [implode(' ', array_map(fn ($i) => "u$i@spirit-hall.test", range(1, intdiv($size, 24))))],
            'obfuscated pattern' => [str_repeat('word at a-b dot ', intdiv($size, 16))],
            'multibyte filler' => [str_repeat('é ü hi@spirit-hall.test ', intdiv($size, 26))],
        ];
    }

    #[Test]
    #[DataProvider('largePages')]
    public function a_large_page_is_read_in_linear_time(string $text): void
    {
        $started = microtime(true);
        $rows = (new EmailExtractor)->extract("<p>$text</p>");
        $elapsed = microtime(true) - $started;

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertLessThanOrEqual(200, mb_strlen($row['snippet']));
            $this->assertTrue(mb_check_encoding($row['snippet'], 'UTF-8'));
        }
        $this->assertLessThan(2.0, $elapsed, sprintf('extract() took %.2f s', $elapsed));
    }

    #[Test]
    public function non_utf8_or_empty_html_returns_empty_list_without_error(): void
    {
        $extractor = new EmailExtractor;

        $this->assertSame([], $extractor->extract(''));
        $this->assertSame([], $extractor->extract("\xff\xfe\xfa<<<>>"));
        $this->assertSame([], $extractor->contactLinks('', 'https://spirit-hall.test/'));
        $this->assertSame([], $extractor->outboundLinks('', 'https://spirit-hall.test/'));

        $rows = $extractor->extract("<p>caf\xe9 hi@spirit-hall.test</p>");
        $this->assertSame('hi@spirit-hall.test', $rows[0]['email']);
    }

    #[Test]
    public function contact_links_are_same_host_and_capped_at_two(): void
    {
        $links = (new EmailExtractor)->contactLinks($this->fixture('own-site'), 'https://spirit-hall.test/');

        $this->assertSame([
            'https://spirit-hall.test/about',
            'https://spirit-hall.test/contact-us',
        ], $links);
    }

    #[Test]
    public function contact_links_match_link_text_ignore_www_and_never_return_the_base(): void
    {
        $html = '<a href="/">Contact</a><a href="/x">Booking info</a><a href="https://elsewhere.test/contact">Contact</a><a href="/shows">Shows</a>';
        $links = (new EmailExtractor)->contactLinks($html, 'https://www.Spirit-Hall.test/');

        $this->assertSame(['https://www.spirit-hall.test/x'], $links);
    }

    #[Test]
    public function outbound_links_exclude_same_host(): void
    {
        $links = (new EmailExtractor)->outboundLinks($this->fixture('own-site'), 'https://spirit-hall.test/');

        $this->assertSame(['https://other-band.test/page'], $links);
    }

    #[Test]
    public function outbound_links_are_distinct_in_document_order_from_a_linktree_page(): void
    {
        $links = (new EmailExtractor)->outboundLinks($this->fixture('linktree'), 'https://linktr.ee/djhollow');

        $this->assertSame([
            'https://hollow-sounds.test/',
            'https://soundcloud.com/djhollow',
            'https://www.instagram.com/djhollow/',
        ], $links);
    }

    #[Test]
    public function bandcamp_page_links_resolve_relative_urls(): void
    {
        $extractor = new EmailExtractor;
        $html = $this->fixture('bandcamp');

        $this->assertSame(
            ['https://moth-parade.test', 'https://instagram.com/mothparade'],
            $extractor->outboundLinks($html, 'https://mothparade.bandcamp.test/')
        );
        $this->assertSame([], $extractor->contactLinks($html, 'https://mothparade.bandcamp.test/'));
    }
}
