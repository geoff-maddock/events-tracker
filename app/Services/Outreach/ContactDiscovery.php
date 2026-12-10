<?php

namespace App\Services\Outreach;

use App\Exceptions\PageFetchException;
use App\Models\EmailOptOut;
use App\Models\EmailSuppression;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\Link;
use App\Models\OutreachSuggestion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Contact discovery for one entity: visits the entity's own linked pages
 * (never a skip-list host), one hop further to a contact page or, from
 * Linktree, to the sites it lists, pulls out likely addresses, drops junk
 * and anything already known or refused, and writes the rest as pending
 * suggestions for review. It never writes a contact.
 */
class ContactDiscovery
{
    /** Confidence order of found_via, best first. */
    private const RANK = ['mailto' => 0, 'jsonld' => 1, 'cfemail' => 2, 'text' => 3, 'obfuscated' => 4];

    /** Failure kinds that mean the site asked not to be crawled. */
    private const BLOCKED_KINDS = ['robots', 'robots_unavailable', 'crawl_delay'];

    private const LINKTREE_HOPS = 3;

    private const DETAIL_LENGTH = 255;

    private const SNIPPET_LENGTH = 255;

    private const SOURCE_URL_LENGTH = 2048;

    public function __construct(
        private readonly PageFetcher $fetcher,
        private readonly EmailExtractor $extractor,
        private readonly JunkEmailFilter $filter,
    ) {
    }

    public function discover(Entity $entity, bool $dryRun = false): DiscoveryResult
    {
        $starts = $this->startUrls($entity);

        if ($starts === []) {
            return $this->finish($entity, new DiscoveryResult(EntityOutreach::DISCOVERY_NO_LINKS, [], 0, 'no web links to check'), $dryRun);
        }

        $maxPages = max(1, (int) config('outreach.max_pages', 6));

        /** @var list<array{url: string, start: bool}> $queue */
        $queue = array_map(fn (string $url) => ['url' => $url, 'start' => true], $starts);
        /** @var array<string, true> $seen */
        $seen = [];
        foreach ($starts as $url) {
            $seen[$this->key($url)] = true;
        }

        $attempts = 0;
        $fetched = 0;
        /** @var list<string> $startFailures failure kinds of start URLs */
        $startFailures = [];
        $startsTried = 0;
        /** @var list<string> $failures */
        $failures = [];
        /** @var array<string, array{email: string, source_url: string, found_via: string, snippet: string}> $candidates */
        $candidates = [];

        while ($queue !== [] && $attempts < $maxPages) {
            ['url' => $url, 'start' => $isStart] = array_shift($queue);
            $attempts++;
            if ($isStart) {
                $startsTried++;
            }

            try {
                $page = $this->fetcher->fetch($url);
            } catch (PageFetchException $e) {
                $failures[] = $e->kind.': '.$this->shortUrl($url);
                if ($isStart) {
                    $startFailures[] = $e->kind;
                }

                continue;
            } catch (Throwable $e) {
                Log::warning('Outreach discovery fetch failed', ['entity_id' => $entity->id, 'url' => $url, 'error' => $e->getMessage()]);
                $failures[] = 'error: '.$this->shortUrl($url);
                if ($isStart) {
                    $startFailures[] = 'error';
                }

                continue;
            }

            $fetched++;
            $seen[$this->key($page->url)] = true;

            foreach ($this->extractor->extract($page->html) as $found) {
                $email = EmailSuppression::normalize($found['email']);
                // source_url, found_via and snippet always describe one finding: the
                // first page's, unless a later page shows the address more reliably
                if (! isset($candidates[$email])
                    || (self::RANK[$found['found_via']] ?? 99) < (self::RANK[$candidates[$email]['found_via']] ?? 99)) {
                    $candidates[$email] = [
                        'email' => $email,
                        'source_url' => mb_substr($page->url, 0, self::SOURCE_URL_LENGTH),
                        'found_via' => $found['found_via'],
                        'snippet' => mb_substr($found['snippet'], 0, self::SNIPPET_LENGTH),
                    ];
                }
            }

            if (! $isStart) {
                continue;
            }

            foreach ($this->hops($page) as $next) {
                $key = $this->key($next);
                if (! isset($seen[$key])) {
                    $seen[$key] = true;
                    $queue[] = ['url' => $next, 'start' => false];
                }
            }
        }

        $suggested = $this->keep($entity, array_values($candidates));

        if (! $dryRun) {
            $suggested = $this->write($entity, $suggested);
        }

        if ($suggested !== []) {
            $status = EntityOutreach::DISCOVERY_FOUND;
        } elseif ($startsTried > 0 && count($startFailures) === $startsTried) {
            $status = array_diff($startFailures, self::BLOCKED_KINDS) === []
                ? EntityOutreach::DISCOVERY_BLOCKED
                : EntityOutreach::DISCOVERY_ERROR;
        } else {
            $status = EntityOutreach::DISCOVERY_NONE;
        }

        $detail = implode('; ', array_merge([$fetched.' '.($fetched === 1 ? 'page' : 'pages')], $failures));

        return $this->finish($entity, new DiscoveryResult($status, $suggested, $fetched, $this->limit($detail)), $dryRun);
    }

    /**
     * The entity's links that are web URLs on hosts that may be requested,
     * in link order, each URL once.
     *
     * @return list<string>
     */
    private function startUrls(Entity $entity): array
    {
        $urls = [];

        foreach ($entity->links()->orderBy('links.id')->get() as $link) {
            /** @var Link $link */
            $url = trim((string) $link->url);
            if (! Link::isWebUrl($url)) {
                continue;
            }
            $host = (string) parse_url($url, PHP_URL_HOST);
            if ($this->filter->isSkippedHost($host)) {
                continue;
            }
            $urls[$this->key($url)] ??= $url;
        }

        return array_values($urls);
    }

    /**
     * Where to go one hop from a start page: the first few non-skipped
     * outbound links from a Linktree page, otherwise contact-like links on
     * the same site.
     *
     * @return list<string>
     */
    private function hops(FetchedPage $page): array
    {
        $host = strtolower((string) parse_url($page->url, PHP_URL_HOST));

        if ($host === 'linktr.ee' || $host === 'www.linktr.ee') {
            $out = [];
            foreach ($this->extractor->outboundLinks($page->html, $page->url) as $url) {
                if (! Link::isWebUrl($url) || $this->filter->isSkippedHost((string) parse_url($url, PHP_URL_HOST))) {
                    continue;
                }
                $out[] = $url;
                if (count($out) === self::LINKTREE_HOPS) {
                    break;
                }
            }

            return $out;
        }

        return $this->extractor->contactLinks($page->html, $page->url);
    }

    /**
     * Drop junk, suppressed and opted-out addresses, the entity's existing
     * contacts, addresses already suggested for it in any state, and
     * addresses rejected everywhere.
     *
     * @param  list<array{email: string, source_url: string, found_via: string, snippet: string}>  $candidates
     * @return list<array{email: string, source_url: string, found_via: string, snippet: string}>
     */
    private function keep(Entity $entity, array $candidates): array
    {
        if ($candidates === []) {
            return [];
        }

        $contactEmails = $entity->contacts()
            ->whereNotNull('contacts.email')
            ->pluck('contacts.email')
            ->map(fn ($email) => EmailSuppression::normalize((string) $email))
            ->flip()
            ->all();

        $alreadySuggested = $entity->outreachSuggestions()->pluck('email')
            ->map(fn ($email) => EmailSuppression::normalize((string) $email))
            ->flip()
            ->all();

        return array_values(array_filter($candidates, function (array $candidate) use ($contactEmails, $alreadySuggested): bool {
            $email = $candidate['email'];

            return $this->filter->reason($email) === null
                && ! isset($contactEmails[$email])
                && ! isset($alreadySuggested[$email])
                && ! EmailSuppression::isSuppressed($email)
                && ! EmailOptOut::isOptedOut($email, EmailOptOut::LIST_ENTITY_CONTACT)
                && ! OutreachSuggestion::isRejectedEverywhere($email);
        }));
    }

    /**
     * Insert the suggestions as pending; a row another run wrote in the
     * meantime is left alone and not counted.
     *
     * @param  list<array{email: string, source_url: string, found_via: string, snippet: string}>  $suggested
     * @return list<array{email: string, source_url: string, found_via: string, snippet: string}>
     */
    private function write(Entity $entity, array $suggested): array
    {
        $written = [];

        foreach ($suggested as $suggestion) {
            $row = OutreachSuggestion::createOrFirst(
                ['entity_id' => $entity->id, 'email' => $suggestion['email']],
                [
                    'source_url' => $suggestion['source_url'],
                    'found_via' => $suggestion['found_via'],
                    'snippet' => $suggestion['snippet'] !== '' ? $suggestion['snippet'] : null,
                    'status' => OutreachSuggestion::STATUS_PENDING,
                ],
            );

            if ($row->wasRecentlyCreated) {
                $written[] = $suggestion;
            }
        }

        return $written;
    }

    private function finish(Entity $entity, DiscoveryResult $result, bool $dryRun): DiscoveryResult
    {
        if (! $dryRun) {
            EntityOutreach::for($entity)->update([
                'discovery_checked_at' => Carbon::now(),
                'discovery_status' => $result->status,
                'discovery_detail' => $result->detail,
            ]);
        }

        return $result;
    }

    /** A URL as compared for "already fetched": lower-case scheme and host, no fragment, no trailing slash. */
    private function key(string $url): string
    {
        $parts = parse_url(trim($url));
        if ($parts === false) {
            return $url;
        }

        $path = rtrim($parts['path'] ?? '', '/');

        return strtolower(($parts['scheme'] ?? '').'://'.($parts['host'] ?? ''))
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($path === '' ? '/' : $path)
            .(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /** host/path for the detail line, without the scheme or a bare "/". */
    private function shortUrl(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        return $host.($path !== '' && $path !== '/' ? $path : '');
    }

    private function limit(string $text): string
    {
        return mb_strlen($text) > self::DETAIL_LENGTH ? mb_substr($text, 0, self::DETAIL_LENGTH - 1).'…' : $text;
    }
}
