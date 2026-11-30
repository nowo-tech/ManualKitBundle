<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Support;

use Nowo\ManualKitBundle\Settings\ManualKitConfig;
use Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface;

/**
 * 1.16: a host's own runtime settings source (e.g. a secret manager), registered by aliasing the port.
 */
final class HostManualKitConfigProvider implements ManualKitConfigProviderInterface
{
    public const string API_KEY = 'host-key:fx';

    public function current(): ManualKitConfig
    {
        return new ManualKitConfig(self::API_KEY, '', 7.0, 14.0, 'more');
    }
}
