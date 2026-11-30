<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\Settings;

use Iterator;
use Nowo\ManualKitBundle\Settings\EndpointPolicy;
use Nowo\ManualKitBundle\Settings\InvalidManualKitConfigException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * 1.16 (audit ZFI-M1): an endpoint that does not come from the bundle configuration must pass env-only guards before
 * the key or a text is sent.
 */
final class EndpointPolicyTest extends TestCase
{
    public function testTheConfiguredAndTheBuiltInEndpointsAreTrusted(): void
    {
        $policy = new EndpointPolicy('http://10.0.0.5:5000/', [], false, static fn (): never => throw new RuntimeException('no lookup expected'));

        self::assertSame([], $policy->check('libretranslate', 'http://10.0.0.5:5000'), 'the configured URL keeps the 1.15 behaviour');
        self::assertSame([], $policy->check('deepl', ''), 'the built-in DeepL endpoint');
    }

    public function testAllowedEndpointsArePinnedToTheCheckedAddress(): void
    {
        $policy = new EndpointPolicy('', [' Libre.Example ', 'libretranslate'], true, static fn (string $host): array => ['93.184.216.34', '93.184.216.35']);

        self::assertSame(['api.deepl.com' => '93.184.216.34'], $policy->check('deepl', 'https://api.deepl.com'));
        self::assertSame(['api-free.deepl.com' => '93.184.216.34'], $policy->check('deepl', 'https://API-FREE.deepl.com:443/'));
        self::assertSame(['libre.example' => '93.184.216.34'], $policy->check('libretranslate', 'https://libre.example/'));
        self::assertSame(['libretranslate' => '93.184.216.34'], $policy->check('libretranslate', 'http://libretranslate:5000'), 'http with allow_http');
    }

    public function testAPublicIpLiteralNeedsNoLookup(): void
    {
        $policy = new EndpointPolicy('', ['93.184.216.34'], false, static fn (): never => throw new RuntimeException('no lookup expected'));

        self::assertSame([], $policy->check('libretranslate', 'https://93.184.216.34'));
    }

    /**
     * @return Iterator<string, array{string, string, list<string>, bool, list<string>, string}>
     */
    public static function refusedProvider(): Iterator
    {
        $public = ['93.184.216.34'];
        yield 'deepl other host' => ['deepl', 'https://attacker.example', [], false, $public, 'https://api.deepl.com or https://api-free.deepl.com'];
        yield 'deepl look-alike host' => ['deepl', 'https://api.deepl.com.attacker.example', [], false, $public, 'https://api.deepl.com'];
        yield 'deepl over http' => ['deepl', 'http://api.deepl.com', [], false, $public, 'https://api.deepl.com'];
        yield 'deepl other port' => ['deepl', 'https://api.deepl.com:8443', [], false, $public, 'https://api.deepl.com'];
        yield 'deepl host in the libre allowlist' => ['deepl', 'https://libre.example', ['libre.example'], true, $public, 'https://api.deepl.com'];
        yield 'libre not listed' => ['libretranslate', 'https://attacker.example', ['libre.example'], false, $public, 'allowed_hosts'];
        yield 'libre subdomain not listed' => ['libretranslate', 'https://x.libre.example', ['libre.example'], false, $public, 'allowed_hosts'];
        yield 'libre empty allowlist' => ['libretranslate', 'https://libre.example', [], false, $public, 'allowed_hosts'];
        yield 'libre over http' => ['libretranslate', 'http://libre.example', ['libre.example'], false, $public, 'https is required'];
        yield 'unresolvable' => ['libretranslate', 'https://libre.example', ['libre.example'], false, [], 'could not be resolved'];
        yield 'private 10/8' => ['libretranslate', 'https://libre.example', ['libre.example'], false, ['10.0.0.5'], 'private, loopback'];
        yield 'private 192.168/16' => ['libretranslate', 'https://libre.example', ['libre.example'], false, ['192.168.1.2'], 'private, loopback'];
        yield 'loopback' => ['libretranslate', 'https://libre.example', ['libre.example'], false, ['127.0.0.1'], 'private, loopback'];
        yield 'link-local metadata' => ['libretranslate', 'https://libre.example', ['libre.example'], false, ['169.254.169.254'], 'private, loopback'];
        yield 'CGNAT' => ['libretranslate', 'https://libre.example', ['libre.example'], false, ['100.64.0.1'], 'private, loopback'];
        yield 'one private answer of two' => ['libretranslate', 'https://libre.example', ['libre.example'], false, ['93.184.216.34', '10.1.1.1'], 'private, loopback'];
        yield 'deepl host resolving inside' => ['deepl', 'https://api.deepl.com', [], false, ['172.16.0.1'], 'private, loopback'];
        yield 'loopback literal' => ['libretranslate', 'https://127.0.0.1', ['127.0.0.1'], false, $public, 'private, loopback'];
        yield 'IPv6 loopback literal' => ['libretranslate', 'https://[::1]:5000', ['::1'], false, $public, 'private, loopback'];
        yield 'IPv6 link-local literal' => ['libretranslate', 'https://[fe80::1]', ['fe80::1'], false, $public, 'private, loopback'];
    }

    /**
     * @param list<string> $allowedHosts
     * @param list<string> $ips
     */
    #[DataProvider('refusedProvider')]
    public function testRefusedEndpointsFailClosed(string $provider, string $url, array $allowedHosts, bool $allowHttp, array $ips, string $reason): void
    {
        try {
            new EndpointPolicy('https://configured.example', $allowedHosts, $allowHttp, static fn (): array => $ips)->check($provider, $url);
            self::fail('The endpoint must be refused.');
        } catch (InvalidManualKitConfigException $e) {
            self::assertSame('machine_translation.url', $e->setting);
            self::assertStringContainsString('the endpoint is refused', $e->getMessage());
            self::assertStringContainsString($reason, $e->getMessage());
            self::assertStringNotContainsString($url, $e->getMessage(), 'the URL is not echoed');
        }
    }

    /** The system resolver: `localhost` resolves to loopback (hosts file), `.invalid` never resolves. */
    public function testTheSystemResolver(): void
    {
        $policy = new EndpointPolicy('', ['localhost', 'nothing.invalid']);

        try {
            $policy->check('libretranslate', 'https://localhost');
            self::fail('localhost must be refused.');
        } catch (InvalidManualKitConfigException $e) {
            self::assertStringContainsString('private, loopback', $e->getMessage());
        }

        $this->expectException(InvalidManualKitConfigException::class);
        $this->expectExceptionMessage('could not be resolved');
        $policy->check('libretranslate', 'https://nothing.invalid');
    }
}
