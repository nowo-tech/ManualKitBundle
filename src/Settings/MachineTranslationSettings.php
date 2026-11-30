<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

use JsonSerializable;
use LogicException;
use SensitiveParameter;

use function in_array;
use function is_finite;
use function max;
use function min;
use function parse_url;
use function preg_match;
use function sprintf;
use function strlen;
use function strtolower;
use function trim;

/**
 * The machine translation settings of one provider request, validated and clamped by the bundle (1.16,
 * REQ-RUNTIME-004 rule 8): whatever {@see ManualKitConfigProviderInterface} returns, the provider is never trusted.
 *
 * - A missing required value, a malformed API key or URL, an unknown formality or a non-finite number throws
 *   {@see InvalidManualKitConfigException} before any request is sent (fail closed); the message never holds the key.
 * - Timeouts are clamped: `timeout` to 1 – 600 s, `max_duration` to `timeout` – 3600 s.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class MachineTranslationSettings implements JsonSerializable
{
    private function __construct(
        #[SensitiveParameter]
        public string $apiKey,
        public string $url,
        public float $timeout,
        public float $maxDuration,
        public string $formality,
    ) {
    }

    /**
     * Validates and clamps the settings a provider returned.
     *
     * @param ManualKitConfig $config what the provider returned
     * @param bool $apiKeyRequired the request cannot be sent without a key (DeepL)
     * @param bool $urlRequired the request cannot be sent without an endpoint (LibreTranslate)
     *
     * @throws InvalidManualKitConfigException
     */
    public static function fromConfig(ManualKitConfig $config, bool $apiKeyRequired, bool $urlRequired): self
    {
        $apiKey = trim($config->machineTranslationApiKey);
        if ($apiKey === '' && $apiKeyRequired) {
            throw new InvalidManualKitConfigException('machine_translation.api_key', 'it is missing. Set it in the bundle configuration (e.g. %env(DEEPL_API_KEY)%) or in the "manual_kit" Instance Settings section.');
        }
        if ($apiKey !== '' && (strlen($apiKey) > ManualKitSettings::MAX_API_KEY_LENGTH || preg_match('/^[\x21-\x7E]+$/', $apiKey) !== 1)) {
            throw new InvalidManualKitConfigException('machine_translation.api_key', sprintf('expected printable ASCII without spaces, at most %d characters (the value is not shown).', ManualKitSettings::MAX_API_KEY_LENGTH));
        }

        $url = trim($config->machineTranslationUrl);
        if ($url === '' && $urlRequired) {
            throw new InvalidManualKitConfigException('machine_translation.url', 'it is missing. Set the provider base URL (e.g. http://libretranslate:5000).');
        }
        if ($url !== '' && !self::isHttpUrl($url)) {
            throw new InvalidManualKitConfigException('machine_translation.url', sprintf('expected an absolute http(s) URL without credentials, at most %d characters.', ManualKitSettings::MAX_URL_LENGTH));
        }

        $formality = $config->machineTranslationFormality;
        if (!in_array($formality, ManualKitSettings::FORMALITIES, true)) {
            throw new InvalidManualKitConfigException('machine_translation.formality', 'expected "default", "less" or "more".');
        }

        $timeout     = self::seconds('machine_translation.timeout', $config->machineTranslationTimeout, ManualKitSettings::MIN_SECONDS, ManualKitSettings::MAX_TIMEOUT);
        $maxDuration = self::seconds('machine_translation.max_duration', $config->machineTranslationMaxDuration, $timeout, ManualKitSettings::MAX_DURATION);

        return new self($apiKey, $url, $timeout, $maxDuration, $formality);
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
            'apiKey'      => $this->apiKey === '' ? '' : '***',
            'url'         => $this->url,
            'timeout'     => $this->timeout,
            'maxDuration' => $this->maxDuration,
            'formality'   => $this->formality,
        ];
    }

    private static function seconds(string $setting, float $value, float $min, float $max): float
    {
        if (!is_finite($value)) {
            throw new InvalidManualKitConfigException($setting, 'expected a finite number of seconds.');
        }

        return min($max, max($min, $value));
    }

    private static function isHttpUrl(string $url): bool
    {
        if (strlen($url) > ManualKitSettings::MAX_URL_LENGTH || preg_match('/^[^\s\x00-\x1F\x7F]+$/', $url) !== 1) {
            return false;
        }
        $parts = parse_url($url);

        return $parts !== false
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }
}
