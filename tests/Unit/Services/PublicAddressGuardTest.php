<?php

namespace Tests\Unit\Services;

use App\Exceptions\UnsafeUrlException;
use App\Services\Http\PublicAddressGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PublicAddressGuardTest extends TestCase
{
    private const PUBLIC_IP = '93.184.216.34';

    private function guard(array $hosts = []): PublicAddressGuard
    {
        return new PublicAddressGuard(fn (string $host) => $hosts[$host] ?? []);
    }

    public static function nonPublicAddresses(): array
    {
        return [
            'loopback' => ['127.0.0.1', 'https://127.0.0.1/'],
            'private 10/8' => ['10.0.0.5', 'https://10.0.0.5/'],
            'private 192.168/16' => ['192.168.1.1', 'https://192.168.1.1/'],
            'link-local metadata' => ['169.254.169.254', 'https://169.254.169.254/'],
            'ipv6 loopback' => ['::1', 'https://[::1]/'],
            'ipv6 ula' => ['fc00::1', 'https://[fc00::1]/'],
        ];
    }

    #[Test]
    #[DataProvider('nonPublicAddresses')]
    public function rejects_loopback_private_and_link_local(string $ip, string $url): void
    {
        try {
            $this->guard()->check($url);
            $this->fail("$ip was accepted");
        } catch (UnsafeUrlException $e) {
            $this->assertSame('private', $e->reason);
        }
    }

    #[Test]
    public function rejects_a_hostname_that_resolves_to_a_private_address(): void
    {
        $this->expectException(UnsafeUrlException::class);

        $this->guard(['internal.example.com' => ['127.0.0.1']])->check('https://internal.example.com/');
    }

    #[Test]
    public function rejects_when_any_resolved_address_is_private(): void
    {
        $guard = $this->guard(['mixed.example.com' => [self::PUBLIC_IP, '10.0.0.5']]);

        try {
            $guard->check('https://mixed.example.com/');
            $this->fail('A host with a private address was accepted');
        } catch (UnsafeUrlException $e) {
            $this->assertSame('private', $e->reason);
        }
    }

    #[Test]
    public function rejects_an_unresolvable_host(): void
    {
        try {
            $this->guard()->check('https://nowhere.example.com/');
            $this->fail('Unresolvable host was accepted');
        } catch (UnsafeUrlException $e) {
            $this->assertSame('resolve', $e->reason);
        }
    }

    #[Test]
    public function rejects_missing_host_credentials_and_other_ports(): void
    {
        $guard = $this->guard(['cdn.example.com' => [self::PUBLIC_IP]]);

        foreach ([
            'host' => 'https:///path',
            'credentials' => 'https://user:pw@cdn.example.com/',
            'port' => 'https://cdn.example.com:8443/',
        ] as $reason => $url) {
            try {
                $guard->check($url);
                $this->fail("$url was accepted");
            } catch (UnsafeUrlException $e) {
                $this->assertSame($reason, $e->reason, $url);
            }
        }
    }

    #[Test]
    public function allows_http_only_when_asked(): void
    {
        $guard = $this->guard(['cdn.example.com' => [self::PUBLIC_IP]]);

        try {
            $guard->check('http://cdn.example.com/');
            $this->fail('http was accepted by default');
        } catch (UnsafeUrlException $e) {
            $this->assertSame('scheme', $e->reason);
        }

        $result = $guard->check('http://cdn.example.com/', ['https', 'http']);

        $this->assertSame(['host' => 'cdn.example.com', 'port' => 80, 'ip' => self::PUBLIC_IP], $result);

        $this->expectException(UnsafeUrlException::class);
        $guard->check('ftp://cdn.example.com/', ['https', 'http']);
    }

    #[Test]
    public function returns_the_address_to_pin(): void
    {
        $this->assertSame(
            ['host' => 'cdn.example.com', 'port' => 443, 'ip' => self::PUBLIC_IP],
            $this->guard(['cdn.example.com' => [self::PUBLIC_IP, '8.8.8.8']])->check('https://CDN.example.com/page')
        );
        $this->assertSame(
            ['host' => '93.184.216.34', 'port' => 443, 'ip' => '93.184.216.34'],
            $this->guard()->check('https://93.184.216.34/')
        );
    }
}
