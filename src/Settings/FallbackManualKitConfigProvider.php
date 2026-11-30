<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

/**
 * {@see ManualKitConfigProviderInterface} that serves the bundle configuration (`nowo_manual_kit.machine_translation.*`,
 * typically `%env()%` placeholders) and never reads a database (1.16). The default without the Instance Settings
 * opt-in, so a host that does not opt in keeps the 1.15 behaviour. Stateless (worker-safe).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class FallbackManualKitConfigProvider implements ManualKitConfigProviderInterface
{
    /**
     * @param ManualKitConfig $config bundle configuration
     */
    public function __construct(
        private ManualKitConfig $config,
    ) {
    }

    /**
     * The configured values.
     */
    public function current(): ManualKitConfig
    {
        return $this->config;
    }
}
