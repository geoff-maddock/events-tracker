<?php

namespace App\Services\Outreach;

use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\UriInterface;
use GuzzleHttp\Psr7\UriResolver;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Pulls likely email addresses and candidate follow-up links out of an HTML
 * page. Pure pattern matching: no network, no junk filtering (that is
 * JunkEmailFilter's job).
 */
class EmailExtractor
{
    /** Confidence order, best first. */
    private const RANK = ['mailto' => 0, 'jsonld' => 1, 'cfemail' => 2, 'text' => 3, 'obfuscated' => 4];

    /** Common words that precede " at " in prose; never the local part of a bare-word obfuscation. */
    private const NOT_A_NAME = [
        'look', 'us', 'me', 'find', 'follow', 'tickets', 'show', 'shows', 'streaming',
        'available', 'out', 'here', 'listen', 'meet', 'visit', 'see', 'now', 'only', 'live',
    ];

    private const SNIPPET_LENGTH = 200;

    private const LOCAL = '[A-Za-z0-9._%+-]+';

    private const DOMAIN = '(?:[A-Za-z0-9-]+\.)+[A-Za-z]{2,24}';

    private const CONTACT_PATTERN = '/\b(contact|about|booking|info)\b/i';

    /**
     * @return list<array{email: string, found_via: string, snippet: string}>
     */
    public function extract(string $html): array
    {
        $doc = $this->load($html);
        if ($doc === null) {
            return [];
        }

        $xpath = new \DOMXPath($doc);
        $text = $this->visibleText($xpath);

        /** @var array<string, array{email: string, found_via: string, snippet: string}> $found */
        $found = [];
        $add = function (string $email, string $via, string $snippet) use (&$found): void {
            $email = $this->clean($email);
            if (! $this->isAddress($email)) {
                return;
            }
            if (! isset($found[$email]) || self::RANK[$via] < self::RANK[$found[$email]['found_via']]) {
                $found[$email] = ['email' => $email, 'found_via' => $via, 'snippet' => $snippet];
            }
        };

        // 1. mailto: links
        foreach ($xpath->query('//a[@href]') ?: [] as $a) {
            if (! $a instanceof \DOMElement) {
                continue;
            }
            $href = trim($a->getAttribute('href'));
            if (stripos($href, 'mailto:') !== 0) {
                continue;
            }
            $value = rawurldecode(substr($href, 7));
            $value = explode('?', $value, 2)[0];
            $label = $this->collapse($a->textContent);
            $context = $this->collapse((string) $a->parentNode?->textContent);
            foreach (explode(',', $value) as $address) {
                $add($address, 'mailto', $this->window($context !== '' ? $context : $label, $label));
            }
        }

        // 2. JSON-LD
        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
            $data = json_decode($script->textContent, true);
            if (! is_array($data)) {
                continue;
            }
            foreach ($this->jsonEmails($data) as $value) {
                $value = trim($value);
                if (stripos($value, 'mailto:') === 0) {
                    $value = substr($value, 7);
                }
                $add($value, 'jsonld', $this->window($text, $this->clean($value)));
            }
        }

        // 3. Cloudflare-protected addresses
        foreach ($xpath->query('//*[@data-cfemail]') ?: [] as $node) {
            if (! $node instanceof \DOMElement) {
                continue;
            }
            $decoded = $this->decodeCf($node->getAttribute('data-cfemail'));
            if ($decoded === null) {
                continue;
            }
            $context = $this->collapse((string) $node->parentNode?->textContent);
            $add($decoded, 'cfemail', $this->window($context, $this->collapse($node->textContent)));
        }

        // 4. addresses in visible text
        $plain = '/(?<![A-Za-z0-9._%+-])'.self::LOCAL.'@'.self::DOMAIN.'(?![A-Za-z0-9_-])/';
        if (preg_match_all($plain, $text, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$raw]) {
                $add($raw, 'text', $this->window($text, $raw));
            }
        }

        // 5. obfuscations in visible text. Bracketed "[at]" / "(at)" may pair with any dot
        // form; a bare-word " at " is only trusted when every dot is a word-form dot too,
        // so prose like "find us at example.com" is not read as an address.
        $label = '[A-Za-z0-9-]+';
        $bracketAt = '\s*[\[(]\s*at\s*[\])]\s*';
        $wordDot = '(?:\s*[\[(]\s*dot\s*[\])]\s*|\s+dot\s+)';
        $anyDot = '(?:\s*[\[(]\s*dot\s*[\])]\s*|\s+dot\s+|\.)';
        $start = '(?<![A-Za-z0-9._%+-])';
        $end = '(?![A-Za-z0-9_-])';
        $patterns = [
            '/'.$start.self::LOCAL.$bracketAt.$label.'(?:'.$anyDot.$label.')+'.$end.'/i',
            '/'.$start.'('.self::LOCAL.')\s+at\s+'.$label.'(?:'.$wordDot.$label.')+'.$end.'/i',
        ];
        foreach ($patterns as $i => $pattern) {
            if (! preg_match_all($pattern, $text, $m)) {
                continue;
            }
            foreach ($m[0] as $n => $raw) {
                if ($i === 1) {
                    $local = strtolower($m[1][$n]);
                    if (strlen($local) < 2 || in_array($local, self::NOT_A_NAME, true)) {
                        continue;
                    }
                }
                $normal = preg_replace('/\s*[\[(]\s*at\s*[\])]\s*|\s+at\s+/i', '@', $raw, 1);
                $normal = preg_replace('/\s*[\[(]\s*dot\s*[\])]\s*|\s+dot\s+/i', '.', (string) $normal);
                $add((string) $normal, 'obfuscated', $this->window($text, $raw));
            }
        }

        return array_values($found);
    }

    /**
     * Up to two same-host links whose path or text looks like a contact page.
     *
     * @return list<string>
     */
    public function contactLinks(string $html, string $baseUrl): array
    {
        $out = [];
        foreach ($this->links($html, $baseUrl) as [$uri, $label]) {
            if ($this->sameHost($uri, $baseUrl)
                && (preg_match(self::CONTACT_PATTERN, $uri->getPath()) || preg_match(self::CONTACT_PATTERN, $label))) {
                $out[(string) $uri] = true;
                if (count($out) === 2) {
                    break;
                }
            }
        }

        return array_map('strval', array_keys($out));
    }

    /**
     * Distinct http(s) links to other hosts, in document order.
     *
     * @return list<string>
     */
    public function outboundLinks(string $html, string $baseUrl): array
    {
        $out = [];
        foreach ($this->links($html, $baseUrl) as [$uri]) {
            if (! $this->sameHost($uri, $baseUrl)) {
                $out[(string) $uri] = true;
            }
        }

        return array_map('strval', array_keys($out));
    }

    /**
     * Absolute http(s) links, fragment dropped, excluding the base URL itself.
     *
     * @return list<array{0: UriInterface, 1: string}>
     */
    private function links(string $html, string $baseUrl): array
    {
        $doc = $this->load($html);
        if ($doc === null) {
            return [];
        }

        try {
            $base = new Uri($baseUrl);
        } catch (\InvalidArgumentException) {
            return [];
        }
        $baseKey = rtrim((string) $base->withFragment(''), '/');

        $out = [];
        foreach ((new \DOMXPath($doc))->query('//a[@href]') ?: [] as $a) {
            if (! $a instanceof \DOMElement) {
                continue;
            }
            $href = trim($a->getAttribute('href'));
            if ($href === '') {
                continue;
            }
            try {
                $uri = UriResolver::resolve($base, new Uri($href))->withFragment('');
            } catch (\InvalidArgumentException) {
                continue;
            }
            if (! in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getHost() === '') {
                continue;
            }
            if (rtrim((string) $uri, '/') === $baseKey) {
                continue;
            }
            $out[] = [$uri, $this->collapse($a->textContent)];
        }

        return $out;
    }

    private function sameHost(UriInterface $uri, string $baseUrl): bool
    {
        return $this->host($uri->getHost()) === $this->host((string) parse_url($baseUrl, PHP_URL_HOST));
    }

    private function host(string $host): string
    {
        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private function load(string $html): ?\DOMDocument
    {
        if (trim($html) === '') {
            return null;
        }
        if (! mb_check_encoding($html, 'UTF-8')) {
            // Pages in a legacy encoding: read them as Windows-1252 rather than lose them.
            $html = mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        }

        try {
            $crawler = new Crawler;
            $crawler->addHtmlContent($html, 'UTF-8');
            $node = $crawler->getNode(0);

            return $node?->ownerDocument;
        } catch (\Throwable) {
            return null;
        }
    }

    private function visibleText(\DOMXPath $xpath): string
    {
        $parts = [];
        $nodes = $xpath->query('//text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::template)]');
        foreach ($nodes ?: [] as $node) {
            $parts[] = $node->nodeValue;
        }

        return $this->collapse(implode(' ', $parts));
    }

    /**
     * @return list<string>
     */
    private function jsonEmails(mixed $data): array
    {
        $out = [];
        if (! is_array($data)) {
            return $out;
        }
        foreach ($data as $key => $value) {
            if ($key === 'email') {
                foreach ((array) $value as $v) {
                    if (is_string($v)) {
                        $out[] = $v;
                    }
                }
            } elseif (is_array($value)) {
                $out = array_merge($out, $this->jsonEmails($value));
            }
        }

        return $out;
    }

    private function decodeCf(string $hex): ?string
    {
        if (strlen($hex) < 4 || strlen($hex) % 2 !== 0 || ! ctype_xdigit($hex)) {
            return null;
        }
        $key = hexdec(substr($hex, 0, 2));
        $out = '';
        for ($i = 2; $i < strlen($hex); $i += 2) {
            $out .= chr(hexdec(substr($hex, $i, 2)) ^ $key);
        }

        return $out;
    }

    private function clean(string $email): string
    {
        return strtolower(rtrim(trim($email), ".,;) \t\n\r"));
    }

    private function isAddress(string $email): bool
    {
        return (bool) preg_match('/^'.self::LOCAL.'@'.self::DOMAIN.'$/', $email);
    }

    private function collapse(string $text): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /** Up to SNIPPET_LENGTH characters of $text around the first occurrence of $needle. */
    private function window(string $text, string $needle): string
    {
        $text = $this->collapse($text);
        $length = mb_strlen($text);
        if ($length <= self::SNIPPET_LENGTH) {
            return $text;
        }
        $pos = $needle === '' ? false : mb_stripos($text, $needle);
        $pos = $pos === false ? 0 : $pos;
        $start = max(0, $pos - intdiv(self::SNIPPET_LENGTH - mb_strlen($needle), 2));
        $start = min($start, $length - self::SNIPPET_LENGTH);

        return trim(mb_substr($text, $start, self::SNIPPET_LENGTH));
    }
}
