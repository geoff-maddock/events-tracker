<?php

namespace App\Services\Http;

use App\Exceptions\UnsafeUrlException;

/**
 * The SSRF guard shared by the server-side fetchers: decides whether a URL
 * may be requested and returns the validated address the request must be
 * pinned to, so a DNS rebind between the check and the connect cannot
 * redirect it.
 *
 * Enforced for every caller: a host is present, the scheme is one the caller
 * allows, no credentials in the URL, only the scheme's standard port
 * (443 for https, 80 for http), and every address the host resolves to
 * (or the IP literal itself) is globally routable, IPv4 and IPv6.
 */
class PublicAddressGuard
{
    private const DEFAULT_PORTS = ['https' => 443, 'http' => 80];

    /** @var callable(string): array<int, string> */
    private $resolver;

    /**
     * @param  (callable(string): array<int, string>)|null  $resolver  maps a hostname to its
     *         IP addresses; injectable so tests do not need DNS
     */
    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver ?? [$this, 'resolveHost'];
    }

    /**
     * Enforce scheme, host and address-space rules for one URL.
     *
     * @param  array<int, string>  $schemes  lowercase schemes the caller accepts
     * @return array{host: string, port: int, ip: string}  the lowercased host without IPv6
     *         brackets, the port, and the first validated address to pin the connection to
     *
     * @throws UnsafeUrlException
     */
    public function check(string $url, array $schemes = ['https']): array
    {
        $parts = parse_url($url);

        if ($parts === false || empty($parts['host'])) {
            throw new UnsafeUrlException('The URL is not valid.', 'host');
        }

        $scheme = strtolower($parts['scheme'] ?? '');

        if (!in_array($scheme, $schemes, true) || !isset(self::DEFAULT_PORTS[$scheme])) {
            throw new UnsafeUrlException('The URL scheme is not allowed.', 'scheme');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('URLs with credentials are not allowed.', 'credentials');
        }

        $host = strtolower(trim($parts['host'], '[]'));
        $port = (int) ($parts['port'] ?? self::DEFAULT_PORTS[$scheme]);

        if ($port !== self::DEFAULT_PORTS[$scheme]) {
            throw new UnsafeUrlException('Only the standard port is allowed.', 'port');
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false
            ? [$host]
            : ($this->resolver)($host);

        if ($addresses === []) {
            throw new UnsafeUrlException('The host in the URL could not be resolved.', 'resolve');
        }

        foreach ($addresses as $address) {
            if (!$this->isGlobalAddress($address)) {
                throw new UnsafeUrlException('The URL must point to a public host.', 'private');
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $addresses[0]];
    }

    /**
     * True when $ip is a globally routable unicast address — i.e. not
     * loopback, link-local (incl. the 169.254.169.254 metadata endpoint),
     * RFC1918 / ULA, CGNAT, multicast, unspecified or otherwise reserved.
     */
    public function isGlobalAddress(string $ip): bool
    {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE;

        if (filter_var($ip, FILTER_VALIDATE_IP, $flags) === false) {
            return false;
        }

        $packed = inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            $first = ord($packed[0]);
            $second = ord($packed[1]);

            // 100.64.0.0/10 (CGNAT, used for cloud metadata by some providers), 224.0.0.0/4 multicast
            return !(($first === 100 && $second >= 64 && $second <= 127) || $first >= 224);
        }

        // IPv4-mapped (::ffff:a.b.c.d) and IPv4-compatible addresses: judge the embedded IPv4
        if (substr($packed, 0, 10) === str_repeat("\0", 10) && in_array(substr($packed, 10, 2), ["\xff\xff", "\0\0"], true)) {
            return $this->isGlobalAddress(inet_ntop(substr($packed, 12)));
        }

        // ff00::/8 multicast
        return ord($packed[0]) !== 0xff;
    }

    /** Default resolver: A and AAAA records for the host. */
    private function resolveHost(string $host): array
    {
        $addresses = [];

        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;

            if ($ip !== null) {
                $addresses[] = $ip;
            }
        }

        // dns_get_record ignores /etc/hosts; gethostbynamel covers that case
        if ($addresses === []) {
            $addresses = gethostbynamel($host) ?: [];
        }

        return array_values(array_unique($addresses));
    }
}
