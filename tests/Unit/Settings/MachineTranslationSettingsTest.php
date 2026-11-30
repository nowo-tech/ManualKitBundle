<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\Settings;

use Iterator;
use LogicException;
use Nowo\ManualKitBundle\Settings\InvalidManualKitConfigException;
use Nowo\ManualKitBundle\Settings\MachineTranslationSettings;
use Nowo\ManualKitBundle\Settings\ManualKitConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function print_r;
use function str_repeat;

use const INF;
use const NAN;

/**
 * 1.16 (REQ-RUNTIME-004 rule 8): every value a provider returns is validated and clamped; a missing or invalid one
 * fails closed with a message that never holds the key.
 */
final class MachineTranslationSettingsTest extends TestCase
{
    public function testValidValuesAreKeptAndTrimmed(): void
    {
        $settings = MachineTranslationSettings::fromConfig(new ManualKitConfig(' key:fx ', ' https://deepl.example/ ', 5.0, 20.0, 'less'), true, false);

        self::assertSame('key:fx', $settings->apiKey);
        self::assertSame('https://deepl.example/', $settings->url);
        self::assertSame(5.0, $settings->timeout);
        self::assertSame(20.0, $settings->maxDuration);
        self::assertSame('less', $settings->formality);
    }

    public function testOptionalValuesMayBeEmpty(): void
    {
        $settings = MachineTranslationSettings::fromConfig(new ManualKitConfig(), false, false);

        self::assertSame('', $settings->apiKey);
        self::assertSame('', $settings->url);
        self::assertSame(30.0, $settings->timeout);
        self::assertSame(120.0, $settings->maxDuration);
        self::assertSame('default', $settings->formality);
    }

    public function testTimeoutsAreClamped(): void
    {
        $low = MachineTranslationSettings::fromConfig(new ManualKitConfig('k', '', 0.0, -5.0), true, false);
        self::assertSame(1.0, $low->timeout);
        self::assertSame(1.0, $low->maxDuration, 'never below the idle timeout');

        $high = MachineTranslationSettings::fromConfig(new ManualKitConfig('k', '', 9999.0, 99999.0), true, false);
        self::assertSame(600.0, $high->timeout);
        self::assertSame(3600.0, $high->maxDuration);

        $inverted = MachineTranslationSettings::fromConfig(new ManualKitConfig('k', '', 60.0, 10.0), true, false);
        self::assertSame(60.0, $inverted->maxDuration, 'raised to the idle timeout');
    }

    /**
     * @return Iterator<string, array{ManualKitConfig, bool, bool, string, string}>
     */
    public static function invalidProvider(): Iterator
    {
        yield 'missing key' => [new ManualKitConfig('  '), true, false, 'machine_translation.api_key', 'it is missing'];
        yield 'key with a space' => [new ManualKitConfig('se cret'), true, false, 'machine_translation.api_key', 'printable ASCII'];
        yield 'key with a header break' => [new ManualKitConfig("secret\r\nX-Injected: 1"), false, false, 'machine_translation.api_key', 'printable ASCII'];
        yield 'key too long' => [new ManualKitConfig(str_repeat('k', 513)), true, false, 'machine_translation.api_key', 'at most 512'];
        yield 'missing url' => [new ManualKitConfig(), false, true, 'machine_translation.url', 'it is missing'];
        yield 'relative url' => [new ManualKitConfig('', 'libre:5000'), false, true, 'machine_translation.url', 'absolute http(s) URL'];
        yield 'ftp url' => [new ManualKitConfig('', 'ftp://libre'), false, true, 'machine_translation.url', 'absolute http(s) URL'];
        yield 'url with credentials' => [new ManualKitConfig('', 'https://user:pass@libre'), false, true, 'machine_translation.url', 'without credentials'];
        yield 'url with a space' => [new ManualKitConfig('', 'https://libre/a b'), false, true, 'machine_translation.url', 'absolute http(s) URL'];
        yield 'url without host' => [new ManualKitConfig('', 'https:///translate'), false, true, 'machine_translation.url', 'absolute http(s) URL'];
        yield 'url too long' => [new ManualKitConfig('', 'https://libre/' . str_repeat('a', 2048)), false, true, 'machine_translation.url', 'at most 2048'];
        yield 'unknown formality' => [new ManualKitConfig('a-secret-key', '', 30.0, 120.0, 'casual'), true, false, 'machine_translation.formality', '"default", "less" or "more"'];
        yield 'NaN timeout' => [new ManualKitConfig('a-secret-key', '', NAN), true, false, 'machine_translation.timeout', 'finite number'];
        yield 'infinite deadline' => [new ManualKitConfig('a-secret-key', '', 30.0, INF), true, false, 'machine_translation.max_duration', 'finite number'];
    }

    #[DataProvider('invalidProvider')]
    public function testInvalidValuesFailClosed(ManualKitConfig $config, bool $keyRequired, bool $urlRequired, string $setting, string $reason): void
    {
        try {
            MachineTranslationSettings::fromConfig($config, $keyRequired, $urlRequired);
            self::fail('An invalid setting must stop the request.');
        } catch (InvalidManualKitConfigException $e) {
            self::assertSame($setting, $e->setting);
            self::assertStringContainsString('"nowo_manual_kit.' . $setting . '"', $e->getMessage());
            self::assertStringContainsString($reason, $e->getMessage());
            if ($config->machineTranslationApiKey !== '' && trim($config->machineTranslationApiKey) !== '') {
                self::assertStringNotContainsString($config->machineTranslationApiKey, $e->getMessage());
                self::assertStringNotContainsString('secret', $e->getMessage());
            }
        }
    }

    public function testTheKeyIsMaskedInDumps(): void
    {
        $config   = new ManualKitConfig('top-secret-key');
        $settings = MachineTranslationSettings::fromConfig($config, true, false);

        self::assertStringNotContainsString('top-secret-key', print_r($config, true));
        self::assertStringNotContainsString('top-secret-key', print_r($settings, true));
        self::assertStringContainsString('***', print_r($settings, true));
        self::assertSame('', $config->__debugInfo()['machineTranslationUrl']);
        self::assertSame('', new ManualKitConfig()->__debugInfo()['machineTranslationApiKey']);
        self::assertSame('', MachineTranslationSettings::fromConfig(new ManualKitConfig(), false, false)->__debugInfo()['apiKey']);
    }

    /** ZFI-I1: never serialized; json_encode gives the masked view. */
    public function testTheKeyNeverLeavesThroughSerializeOrJson(): void
    {
        $config   = new ManualKitConfig('top-secret-key');
        $settings = MachineTranslationSettings::fromConfig($config, true, false);

        self::assertStringNotContainsString('top-secret-key', (string) json_encode($config));
        self::assertStringNotContainsString('top-secret-key', (string) json_encode($settings));
        foreach ([$config, $settings] as $object) {
            try {
                serialize($object);
                self::fail('A settings object must not be serialized.');
            } catch (LogicException $e) {
                self::assertStringContainsString('cannot be serialized', $e->getMessage());
            }
        }
    }
}
