<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

use JsonSerializable;
use LogicException;
use SensitiveParameter;

use function sprintf;

/**
 * Runtime settings served by {@see ManualKitConfigProviderInterface} (1.16), as the provider gives them: not
 * validated yet ({@see MachineTranslationSettings} validates and clamps them). The API key is a secret: it is masked
 * in `var_dump()` / `print_r()` output and never logged.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ManualKitConfig implements JsonSerializable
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
     * ZFI-I1: never serialized (the key would travel in clear into a cache, a session or a message).
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException(sprintf('%s holds a secret and cannot be serialized.', self::class));
    }

    /**
     * ZFI-I1: `json_encode()` gives the masked view.
     *
     * @return array<string, float|string>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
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
