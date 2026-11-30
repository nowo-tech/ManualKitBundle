<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\Settings;

use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\ManualKitBundle\NowoManualKitBundle;
use Nowo\ManualKitBundle\Settings\FallbackManualKitConfigProvider;
use Nowo\ManualKitBundle\Settings\ManualKitConfig;
use Nowo\ManualKitBundle\Settings\ManualKitConfigResolver;
use Nowo\ManualKitBundle\Settings\ManualKitSettings;
use Nowo\ManualKitBundle\Settings\ManualKitSettingsSection;
use Nowo\ManualKitBundle\Tests\Support\InMemoryInstanceSettings;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_keys;
use function array_map;
use function dirname;
use function explode;
use function file_get_contents;
use function iterator_to_array;
use function preg_match;
use function preg_match_all;
use function trim;

/**
 * 1.16 (REQ-RUNTIME-004): the default provider (bundle configuration), the Instance Settings provider over it, the
 * section and the declared settings list.
 */
final class ConfigProvidersTest extends TestCase
{
    public function testFallbackProviderServesTheBundleConfiguration(): void
    {
        $config = new ManualKitConfig('k', 'https://libre', 5.0, 9.0, 'more');

        self::assertSame($config, new FallbackManualKitConfigProvider($config)->current());
    }

    public function testInstanceSettingsWinOverTheConfiguration(): void
    {
        $store                                    = new InMemoryInstanceSettings();
        $store->secrets['manual_kit.api_key']     = ' stored-key ';
        $store->values['manual_kit.url']          = 'https://deepl.example';
        $store->values['manual_kit.timeout']      = 12;
        $store->values['manual_kit.max_duration'] = 48.5;
        $store->values['manual_kit.formality']    = 'less';

        $config = new ManualKitConfigResolver($store, new ManualKitConfig('env-key', 'https://env.example', 30.0, 120.0, 'more'))->current();

        self::assertSame('stored-key', $config->machineTranslationApiKey);
        self::assertSame('https://deepl.example', $config->machineTranslationUrl);
        self::assertSame(12.0, $config->machineTranslationTimeout);
        self::assertSame(48.5, $config->machineTranslationMaxDuration);
        self::assertSame('less', $config->machineTranslationFormality);
    }

    public function testEmptyInstanceSettingsFallBackToTheConfiguration(): void
    {
        $store                                 = new InMemoryInstanceSettings();
        $store->secrets['manual_kit.api_key']  = '  ';
        $store->values['manual_kit.url']       = '';
        $store->values['manual_kit.formality'] = null;
        $fallbacks                             = new ManualKitConfig('env-key', 'https://env.example', 30.0, 120.0, 'more');

        $config = new ManualKitConfigResolver($store, $fallbacks)->current();

        self::assertEquals($fallbacks, $config);
    }

    public function testEveryCallReadsTheStore(): void
    {
        $store    = new InMemoryInstanceSettings();
        $resolver = new ManualKitConfigResolver($store, new ManualKitConfig('env-key'));

        self::assertSame('env-key', $resolver->current()->machineTranslationApiKey);
        $store->secrets['manual_kit.api_key'] = 'rotated';
        self::assertSame('rotated', $resolver->current()->machineTranslationApiKey, 'a saved value is used by the next call');
    }

    public function testEnvOnlySettingsAreNeverReadFromTheStore(): void
    {
        $store                                 = new InMemoryInstanceSettings();
        $store->values['manual_kit.provider']  = 'libretranslate';
        $store->values['manual_kit.docs_url']  = 'https://evil.example';
        $store->values['manual_kit.directory'] = '/tmp';
        $store->values['manual_kit.service']   = 'app.other';
        new ManualKitConfigResolver($store, new ManualKitConfig())->current();

        self::assertSame(5, $store->reads, 'only the five runtime fields');
        foreach (ManualKitSettings::SETTINGS as $setting) {
            self::assertSame($setting['env_only'], $setting['field'] === null);
        }
    }

    public function testTheSectionDeclaresTheRuntimeFields(): void
    {
        $section = new ManualKitSettingsSection(new ManualKitConfig('env-key', '', 30.0, 120.0, 'default'));

        self::assertSame('manual_kit', $section->getName());
        self::assertSame('settings.manual_kit.label', $section->getLabel());
        self::assertSame(NowoManualKitBundle::TRANSLATION_DOMAIN, $section->getTranslationDomain());
        self::assertSame('settings.manual_kit.intro', $section->getIntro());
        self::assertSame('tabler:book', $section->getIcon());

        $fields = iterator_to_array($section->getFields(), false);
        self::assertSame(['api_key', 'url', 'timeout', 'max_duration', 'formality'], array_map(static fn (SettingField $f): string => $f->name, $fields));
        self::assertTrue($fields[0]->secret, 'the key is an encrypted secret');
        self::assertSame(['api_key'], array_map(static fn (SettingField $f): string => $f->name, array_filter($fields, static fn (SettingField $f): bool => $f->secret)));

        $fallbacks = iterator_to_array($section->getFallbacks(), false);
        self::assertSame(['api_key', 'url', 'timeout', 'max_duration', 'formality'], array_map(static fn (SettingFallback $f): string => $f->field, $fallbacks));
        self::assertSame('env-key', $fallbacks[0]->value());
        self::assertNull($fallbacks[1]->value());
        self::assertSame(30.0, $fallbacks[2]->value());

        $empty = iterator_to_array(new ManualKitSettingsSection(new ManualKitConfig('', 'https://libre'))->getFallbacks(), false);
        self::assertNull($empty[0]->value());
        self::assertSame('https://libre', $empty[1]->value());
    }

    /** REQ-RUNTIME-004 rule 5: the CONFIGURATION.md table and the code list are the same. */
    public function testTheDocumentedTableMatchesTheCode(): void
    {
        $doc = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/CONFIGURATION.md');
        self::assertSame(1, preg_match('/## Runtime settings\n(.*?)\n## /s', $doc, $section));
        preg_match_all('/^\| `([a-z_.]+)` \|(.*)$/m', $section[1], $rows);

        self::assertSame(array_keys(ManualKitSettings::SETTINGS), $rows[1]);
        foreach ($rows[1] as $i => $key) {
            $cells   = array_map(trim(...), explode('|', $rows[2][$i]));
            $setting = ManualKitSettings::SETTINGS[$key];
            self::assertSame($setting['type'], $cells[0], $key . ' type');
            self::assertSame($setting['secret'] ? 'yes' : 'no', $cells[2], $key . ' secret');
            self::assertSame($setting['env_only'] ? 'yes' : 'no', $cells[3], $key . ' env_only');
        }
    }
}
