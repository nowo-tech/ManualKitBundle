<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Support;

/**
 * 1.16 (ZFI-M1): DNS stand-in for the endpoint guard: every host resolves to one public address, so the tests need no
 * network. No request reaches that address (the HTTP client is mocked).
 */
final class StaticHostResolver
{
    public const string ADDRESS = '93.184.216.34';

    /**
     * @return list<string>
     */
    public function __invoke(string $host): array
    {
        return [self::ADDRESS];
    }
}
