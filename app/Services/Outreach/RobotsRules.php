<?php

namespace App\Services\Outreach;

/**
 * The rules of one robots.txt (RFC 9309) that apply to our crawler: the
 * group naming our agent if there is one, else the `*` group. Pure: the
 * fetching and caching are PageFetcher's.
 *
 * Paths are matched against the URL's path plus query. The longest matching
 * rule wins and Allow beats Disallow on a tie; `*` matches any run of
 * characters and a trailing `$` anchors the end. Anything that is not a
 * recognised line is ignored, so a garbage body allows everything.
 */
class RobotsRules
{
    /**
     * @param  list<array{allow: bool, pattern: string}>  $rules
     */
    private function __construct(
        private readonly array $rules,
        private readonly ?float $crawlDelay,
    ) {
    }

    public static function parse(string $body, string $agent = 'ArcaneCityBot'): self
    {
        $agent = strtolower($agent);

        /** @var list<array{agents: list<string>, rules: list<array{allow: bool, pattern: string}>, delay: ?float}> $groups */
        $groups = [];
        $current = null;
        $inAgentLines = false;

        // a leading UTF-8 byte order mark would hide the first field name
        if (str_starts_with($body, "\xEF\xBB\xBF")) {
            $body = substr($body, 3);
        }

        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            $line = trim(explode('#', $line, 2)[0]);

            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }

            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'user-agent') {
                if (!$inAgentLines) {
                    $groups[] = ['agents' => [], 'rules' => [], 'delay' => null];
                    $current = array_key_last($groups);
                    $inAgentLines = true;
                }

                $groups[$current]['agents'][] = strtolower($value);

                continue;
            }

            if ($current === null) {
                // rules before any User-agent line belong to no group
                continue;
            }

            if ($field === 'allow' || $field === 'disallow') {
                $inAgentLines = false;

                if ($value !== '') {
                    $groups[$current]['rules'][] = ['allow' => $field === 'allow', 'pattern' => self::normalise($value)];
                }
            } elseif ($field === 'crawl-delay') {
                $inAgentLines = false;

                if (is_numeric($value) && (float) $value >= 0) {
                    $groups[$current]['delay'] = (float) $value;
                }
            }
        }

        $own = array_values(array_filter($groups, fn (array $group) => self::namesAgent($group['agents'], $agent)));
        $chosen = $own !== [] ? $own : array_values(array_filter($groups, fn (array $group) => in_array('*', $group['agents'], true)));

        $rules = [];
        $delay = null;

        foreach ($chosen as $group) {
            array_push($rules, ...$group['rules']);
            $delay ??= $group['delay'];
        }

        return new self($rules, $delay);
    }

    /** Rebuild from toArray(), for the cache. */
    public static function fromArray(array $data): self
    {
        $rules = [];

        foreach ($data['rules'] ?? [] as $rule) {
            if (is_array($rule) && isset($rule['pattern']) && is_string($rule['pattern'])) {
                $rules[] = ['allow' => (bool) ($rule['allow'] ?? false), 'pattern' => $rule['pattern']];
            }
        }

        $delay = $data['crawl_delay'] ?? null;

        return new self($rules, is_numeric($delay) ? (float) $delay : null);
    }

    /** @return array{rules: list<array{allow: bool, pattern: string}>, crawl_delay: ?float} */
    public function toArray(): array
    {
        return ['rules' => $this->rules, 'crawl_delay' => $this->crawlDelay];
    }

    /** May our crawler fetch this path (path plus query, as in the URL)? */
    public function allows(string $path): bool
    {
        $path = self::normalise($path === '' ? '/' : $path);
        $best = null;

        foreach ($this->rules as $rule) {
            if (!self::matches($rule['pattern'], $path)) {
                continue;
            }

            $length = strlen($rule['pattern']);

            if ($best === null || $length > $best['length'] || ($length === $best['length'] && $rule['allow'])) {
                $best = ['length' => $length, 'allow' => $rule['allow']];
            }
        }

        return $best === null || $best['allow'];
    }

    /** Seconds asked for between requests, or null when robots.txt names none. */
    public function crawlDelay(): ?float
    {
        return $this->crawlDelay;
    }

    /**
     * True when one of the group's user-agent tokens names our agent: the
     * token (without a /version) equals our product token. RFC 9309 matches
     * the whole token, case-insensitively (both are lower-cased by now), so
     * "User-agent: a" is not a group for us.
     *
     * @param  list<string>  $tokens
     */
    private static function namesAgent(array $tokens, string $agent): bool
    {
        foreach ($tokens as $token) {
            $token = trim(explode('/', $token, 2)[0]);

            if ($token !== '' && $token !== '*' && $token === $agent) {
                return true;
            }
        }

        return false;
    }

    /** The product token of a User-Agent string: the part before the first "/". */
    public static function productToken(string $userAgent): string
    {
        return trim(explode('/', trim($userAgent), 2)[0]);
    }

    private static function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');

        if ($anchored) {
            $pattern = substr($pattern, 0, -1);
        }

        $regex = str_replace('\*', '.*', preg_quote($pattern, '#'));

        return preg_match('#^'.$regex.($anchored ? '$' : '').'#s', $path) === 1;
    }

    /**
     * Decode percent-escapes so encoded and literal spellings compare equal,
     * except %2F, which stays encoded since it is not a path separator.
     */
    private static function normalise(string $value): string
    {
        return (string) preg_replace_callback(
            '/%([0-9A-Fa-f]{2})/',
            fn (array $m) => strtoupper($m[1]) === '2F' ? '%2F' : chr((int) hexdec($m[1])),
            $value,
        );
    }
}
