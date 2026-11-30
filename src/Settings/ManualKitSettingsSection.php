<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SectionFallbackProviderInterface;
use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\ManualKitBundle\NowoManualKitBundle;

/**
 * The `manual_kit` Instance Settings section (1.16, registered with `nowo_manual_kit.settings.instance_settings: true`
 * when NowoInstanceSettingsBundle is installed): the machine translation key (encrypted secret), endpoint, timeouts
 * and DeepL register. Empty fields fall back to the bundle configuration, which the section also offers to
 * `nowo:instance-settings:seed-from-fallbacks`. The bundle validates and clamps every stored value when it uses it
 * ({@see MachineTranslationSettings}).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class ManualKitSettingsSection extends AbstractSettingsSection implements SectionFallbackProviderInterface
{
    /**
     * @param ManualKitConfig $fallbacks bundle configuration, copied by the seed
     */
    public function __construct(
        private readonly ManualKitConfig $fallbacks,
    ) {
    }

    /**
     * `manual_kit`.
     */
    public function getName(): string
    {
        return ManualKitSettings::INSTANCE_SETTINGS_SECTION;
    }

    /**
     * Section title key.
     */
    public function getLabel(): string
    {
        return 'settings.manual_kit.label';
    }

    /**
     * `NowoManualKitBundle`.
     */
    public function getTranslationDomain(): string
    {
        return NowoManualKitBundle::TRANSLATION_DOMAIN;
    }

    /**
     * Intro key.
     */
    public function getIntro(): string
    {
        return 'settings.manual_kit.intro';
    }

    /**
     * `tabler:book`.
     */
    public function getIcon(): string
    {
        return 'tabler:book';
    }

    /**
     * Fields in form order.
     *
     * @return iterable<SettingField>
     */
    public function getFields(): iterable
    {
        yield SettingField::secret('api_key', 'settings.manual_kit.api_key', 'settings.manual_kit.api_key_help');
        yield SettingField::url('url', null, 'settings.manual_kit.url', 'settings.manual_kit.url_help');
        yield SettingField::float('timeout', null, 'settings.manual_kit.timeout', 'settings.manual_kit.timeout_help');
        yield SettingField::float('max_duration', null, 'settings.manual_kit.max_duration', 'settings.manual_kit.max_duration_help');
        yield SettingField::choice('formality', [
            'settings.manual_kit.formality_default' => 'default',
            'settings.manual_kit.formality_less'    => 'less',
            'settings.manual_kit.formality_more'    => 'more',
        ], null, 'settings.manual_kit.formality');
    }

    /**
     * The bundle configuration values, for the seed.
     *
     * @return iterable<SettingFallback>
     */
    public function getFallbacks(): iterable
    {
        $f = $this->fallbacks;

        return [
            SettingFallback::secret('api_key', $f->machineTranslationApiKey === '' ? null : $f->machineTranslationApiKey),
            SettingFallback::plain('url', $f->machineTranslationUrl === '' ? null : $f->machineTranslationUrl),
            SettingFallback::plain('timeout', $f->machineTranslationTimeout),
            SettingFallback::plain('max_duration', $f->machineTranslationMaxDuration),
            SettingFallback::plain('formality', $f->machineTranslationFormality),
        ];
    }
}
