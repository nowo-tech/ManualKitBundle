<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

use SensitiveParameter;

/**
 * Runtime settings served by {@see ManualKitConfigProviderInterface} (1.16), as the provider gives them: not
 * validated yet ({@see MachineTranslationSettings} validates and clamps them). The API key is a secret: it is masked
 * in `var_dump()` / `print_r()` output and never logged.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ManualKitConfig
{
    /**
     * @param string $machineTranslationApiKey `machine_translation.api_key` (secret)
     * @param string $machineTranslationUrl `machine_translation.url` ('' = DeepL default endpoint)
     * @param float $machineTranslationTimeout `machine_translation.timeout`, in seconds
     * @param float $machineTranslationMaxDuration `machine_translation.max_duration`, in seconds
     * @param string $machineTranslationFormality `machine_translation.formality` (default, less or more)
     */
    public function __construct(
        #[SensitiveParameter]
        public string $machineTranslationApiKey = '',
        public string $machineTranslationUrl = '',
        public float $machineTranslationTimeout = ManualKitSettings::DEFAULT_TIMEOUT,
        public float $machineTranslationMaxDuration = ManualKitSettings::DEFAULT_MAX_DURATION,
        public string $machineTranslationFormality = 'default',
    ) {
    }

    /**
     * The settings with the API key masked.
     *
     * @return array<string, float|string>
     */
    public function __debugInfo(): array
    {
        return [
            'machineTranslationApiKey'      => $this->machineTranslationApiKey === '' ? '' : '***',
            'machineTranslationUrl'         => $this->machineTranslationUrl,
            'machineTranslationTimeout'     => $this->machineTranslationTimeout,
            'machineTranslationMaxDuration' => $this->machineTranslationMaxDuration,
            'machineTranslationFormality'   => $this->machineTranslationFormality,
        ];
    }
}
