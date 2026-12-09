<?php

namespace App\Services\Outreach;

/**
 * Rejects addresses that are never a real contact (no-reply boxes, platform
 * domains, file names, tracking ids) and says which hosts must never be
 * requested. Pure: no network, no database. Lists live in config/outreach.php.
 */
class JunkEmailFilter
{
    private const MAX_LENGTH = 254;

    /** @var list<string> */
    private array $localParts;

    /** @var list<string> */
    private array $domains;

    /** @var list<string> */
    private array $assetExtensions;

    /** @var list<string> */
    private array $skipHosts;

    /**
     * @param  list<string>|null  $localParts  null reads config('outreach.junk_local_parts')
     * @param  list<string>|null  $domains
     * @param  list<string>|null  $assetExtensions
     * @param  list<string>|null  $skipHosts
     */
    public function __construct(
        ?array $localParts = null,
        ?array $domains = null,
        ?array $assetExtensions = null,
        ?array $skipHosts = null,
    ) {
        $this->localParts = self::lower($localParts ?? config('outreach.junk_local_parts', []));
        $this->domains = self::lower($domains ?? config('outreach.junk_domains', []));
        $this->assetExtensions = self::lower($assetExtensions ?? config('outreach.asset_extensions', []));
        $this->skipHosts = self::lower($skipHosts ?? config('outreach.skip_hosts', []));
    }

    /**
     * Null when the address is acceptable, else one of invalid, asset, hash,
     * local_part, domain.
     */
    public function reason(string $email): ?string
    {
        $email = strtolower(trim($email));

        if ($email === '' || strlen($email) > self::MAX_LENGTH || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'invalid';
        }

        [$local, $domain] = explode('@', $email, 2);
        $domain = rtrim($domain, '.');

        $lastLabel = substr($domain, (int) strrpos($domain, '.') + 1);
        if (in_array($lastLabel, $this->assetExtensions, true)) {
            return 'asset';
        }

        if (preg_match('/^[0-9a-f]{16,}$/', $local) === 1) {
            return 'hash';
        }

        $bare = explode('+', $local, 2)[0];
        if (in_array($bare, $this->localParts, true)) {
            return 'local_part';
        }

        if ($this->hostMatches($domain, $this->domains)) {
            return 'domain';
        }

        return null;
    }

    /** True when the host, or a parent domain of it, is on the skip list. */
    public function isSkippedHost(string $host): bool
    {
        $host = rtrim(strtolower(trim($host)), '.');
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return $host !== '' && $this->hostMatches($host, $this->skipHosts);
    }

    /**
     * Matches the host itself or a parent on a label boundary, never a bare
     * string suffix (google.com does not match googlemail.com).
     *
     * @param  list<string>  $list
     */
    private function hostMatches(string $host, array $list): bool
    {
        $labels = explode('.', $host);
        while ($labels) {
            if (in_array(implode('.', $labels), $list, true)) {
                return true;
            }
            array_shift($labels);
        }

        return false;
    }

    /**
     * @param  array<int, string>  $values
     * @return list<string>
     */
    private static function lower(array $values): array
    {
        return array_values(array_map(strtolower(...), $values));
    }
}
