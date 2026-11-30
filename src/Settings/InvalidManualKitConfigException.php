<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

use RuntimeException;

use function sprintf;

/**
 * A runtime setting is missing or invalid (1.16). The operation that needs it stops (fail closed). The message names
 * the setting, never its value.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class InvalidManualKitConfigException extends RuntimeException
{
    /**
     * @param string $setting the setting key, e.g. `machine_translation.api_key`
     * @param string $reason why it is refused (never the value)
     */
    public function __construct(
        public readonly string $setting,
        string $reason,
    ) {
        parent::__construct(sprintf('Invalid manual kit setting "nowo_manual_kit.%s": %s', $setting, $reason));
    }
}
