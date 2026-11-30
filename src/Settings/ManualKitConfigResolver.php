<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;

use function trim;

/**
 * {@see ManualKitConfigProviderInterface} over the `manual_kit` Instance Settings section (1.16, opt-in with
 * `nowo_manual_kit.settings.instance_settings: true`): every value stored there wins, every value left empty falls
 * back to the bundle configuration. The API key is an encrypted secret of the section.
 *
 * Only the runtime settings are read ({@see ManualKitSettings::SETTINGS} with a `field`): the env-only settings
 * (provider, service, directory, docs_url) never come from the database.
 *
 * Stateless: each call reads the store, whose own memo lasts one request (worker-safe), so a value saved in the admin
 * is used by the next provider request, in every worker, without a rebuild.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ManualKitConfigResolver implements ManualKitConfigProviderInterface
{
    /**
     * @param InstanceSettingsInterface $settings Instance Settings store
     * @param ManualKitConfig $fallbacks bundle configuration
     */
    public function __construct(
        private InstanceSettingsInterface $settings,
        private ManualKitConfig $fallbacks,
    ) {
    }

    /**
     * Stored values over the bundle configuration.
     */
    public function current(): ManualKitConfig
    {
        $f = $this->fallbacks;

        return new ManualKitConfig(
            machineTranslationApiKey: $this->secret('api_key') ?? $f->machineTranslationApiKey,
            machineTranslationUrl: $this->plain('url') ?? $f->machineTranslationUrl,
            machineTranslationTimeout: $this->settings->getFloat($this->key('timeout')) ?? $f->machineTranslationTimeout,
            machineTranslationMaxDuration: $this->settings->getFloat($this->key('max_duration')) ?? $f->machineTranslationMaxDuration,
            machineTranslationFormality: $this->plain('formality') ?? $f->machineTranslationFormality,
        );
    }

    private function key(string $field): string
    {
        return ManualKitSettings::INSTANCE_SETTINGS_SECTION . '.' . $field;
    }

    /** Stored plain value, or null when it is empty (the section defaults are null). */
    private function plain(string $field): ?string
    {
        $value = trim((string) $this->settings->getString($this->key($field)));

        return $value === '' ? null : $value;
    }

    /** Stored secret, or null. */
    private function secret(string $field): ?string
    {
        $value = trim((string) $this->settings->getSecret($this->key($field)));

        return $value === '' ? null : $value;
    }
}
