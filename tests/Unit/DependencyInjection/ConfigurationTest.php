<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\DependencyInjection;

use Nowo\ManualKitBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
    /** 1.13: unset in the tree (an alias of audiences.admin); the extension resolves it to ROLE_ADMIN. */
    public function testAdminRoleIsUnsetByDefault(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [[]]);

        self::assertNull($config['admin_role']);
        self::assertSame([], $config['audiences']);
        self::assertSame('member', $config['default_audience']);
        self::assertSame([], $config['roots']);
    }

    /** '' would show admin chapters and blocks to everybody. */
    public function testEmptyAdminRoleIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new Processor())->processConfiguration(new Configuration(), [['admin_role' => '']]);
    }

    public function testDeviceViewsAreOffByDefault(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [[]]);

        self::assertSame(['enabled' => false, 'breakpoint' => 768, 'image_suffix' => '.phone'], $config['device_views']);

        $custom = (new Processor())->processConfiguration(new Configuration(), [['device_views' => ['enabled' => true, 'breakpoint' => 900, 'image_suffix' => '-mobile']]]);
        self::assertSame(['enabled' => true, 'breakpoint' => 900, 'image_suffix' => '-mobile'], $custom['device_views']);
    }

    /** 1.18: no fallback locale by default (the request locale only, the 1.17 search). */
    public function testSearchFallbackLocalesAreEmptyByDefault(): void
    {
        self::assertSame(['fallback_locales' => []], (new Processor())->processConfiguration(new Configuration(), [[]])['search']);
        self::assertSame(['en', 'pt_BR'], (new Processor())->processConfiguration(new Configuration(), [['search' => ['fallback_locales' => ['en', 'pt_BR']]]])['search']['fallback_locales']);
    }

    public function testValidValuesAreAccepted(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [[
            'source_locale'       => 'pt_BR',
            'locales'             => ['es', 'de-CH', 'zh_Hant_TW'],
            'role'                => '',
            'docs_url'            => 'https://github.com/acme/app/blob/main/docs/',
            'machine_translation' => ['provider' => 'libretranslate', 'url' => 'http://libretranslate:5000', 'timeout' => 5, 'max_duration' => 5, 'allowed_hosts' => ['libre.example', 'libretranslate', '203.0.113.7', '::1'], 'allow_http' => true],
        ]]);

        self::assertSame('', $config['role']);
        self::assertSame(['libre.example', 'libretranslate', '203.0.113.7', '::1'], $config['machine_translation']['allowed_hosts']);
        self::assertTrue($config['machine_translation']['allow_http']);
        self::assertEquals(5.0, $config['machine_translation']['timeout']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'empty directory' => [['directory' => ''], 'The path "nowo_manual_kit.directory" cannot contain an empty value'];
        yield 'bad source locale' => [['source_locale' => 'English'], 'Invalid "nowo_manual_kit.source_locale" "English": expected a locale such as "en" or "pt_BR".'];
        yield 'bad locale entry' => [['locales' => ['es', '../x']], 'Invalid entry "..\/x" in "nowo_manual_kit.locales"'];
        yield 'non-string role' => [['role' => true], '"nowo_manual_kit.role" must be a role / security attribute string'];
        yield 'relative docs url' => [['docs_url' => 'docs/'], '"nowo_manual_kit.docs_url" must be "" or an absolute http(s) URL, got "docs\/".'];
        yield 'javascript docs url' => [['docs_url' => 'javascript:alert(1)'], '"nowo_manual_kit.docs_url" must be "" or an absolute http(s) URL'];
        yield 'empty template' => [['template' => ''], 'The path "nowo_manual_kit.template" cannot contain an empty value'];
        yield 'empty layout' => [['layout' => ''], 'The path "nowo_manual_kit.layout" cannot contain an empty value'];
        yield 'empty cache' => [['cache' => ''], 'The path "nowo_manual_kit.cache" cannot contain an empty value'];
        yield 'unknown key' => [['colour' => 'blue'], 'Unrecognized option "colour" under "nowo_manual_kit"'];
        yield 'allowed host with a scheme' => [['machine_translation' => ['allowed_hosts' => ['https://libre.example']]], '"nowo_manual_kit.machine_translation.allowed_hosts" entries must be host names'];
        yield 'allowed host with a port' => [['machine_translation' => ['allowed_hosts' => ['libre.example:5000']]], 'entries must be host names'];
        yield 'unknown provider' => [['machine_translation' => ['provider' => 'google']], 'Permissible values: "none", "deepl", "libretranslate", "service"'];
        yield 'service without id' => [['machine_translation' => ['provider' => 'service']], '"nowo_manual_kit.machine_translation.service" is required when "provider" is "service"'];
        yield 'libretranslate without url' => [['machine_translation' => ['provider' => 'libretranslate']], '"nowo_manual_kit.machine_translation.url" is required when "provider" is "libretranslate"'];
        yield 'deepl without key' => [['machine_translation' => ['provider' => 'deepl']], '"nowo_manual_kit.machine_translation.api_key" is required when "provider" is "deepl" (e.g. %env(DEEPL_API_KEY)%).'];
        yield 'ftp provider url' => [['machine_translation' => ['url' => 'ftp://libre']], '"nowo_manual_kit.machine_translation.url" must be "" or an absolute http(s) URL'];
        yield 'zero timeout' => [['machine_translation' => ['timeout' => 0]], 'The value 0 is too small for path "nowo_manual_kit.machine_translation.timeout". Should be greater than or equal to 1'];
        yield 'device suffix with a path' => [['device_views' => ['image_suffix' => '/../x']], '"nowo_manual_kit.device_views.image_suffix" must be one of "." "_" "-" followed by 1 to 32 letters, digits, "_" or "-" (e.g. ".phone"), got "\/..\/x".'];
        yield 'device suffix not a string' => [['device_views' => ['image_suffix' => ['.phone']]], 'nowo_manual_kit.device_views.image_suffix'];
        yield 'device breakpoint too small' => [['device_views' => ['breakpoint' => 100]], 'The value 100 is too small for path "nowo_manual_kit.device_views.breakpoint". Should be greater than or equal to 240'];
        yield 'bad fallback locale' => [['search' => ['fallback_locales' => ['en', 'EN!']]], 'Invalid entry "EN!" in "nowo_manual_kit.search.fallback_locales": expected locales such as "en" or "pt_BR".'];
        yield 'fallback locale with a path' => [['search' => ['fallback_locales' => ['../en']]], 'Invalid entry "..\/en" in "nowo_manual_kit.search.fallback_locales"'];
        yield 'fallback locale not a string' => [['search' => ['fallback_locales' => [['en']]]], 'nowo_manual_kit.search.fallback_locales'];
        yield 'fallback locale twice' => [['search' => ['fallback_locales' => ['en', 'es', 'en']]], '"nowo_manual_kit.search.fallback_locales" lists a locale twice'];
        yield 'device breakpoint not an integer' => [['device_views' => ['breakpoint' => '768px']], 'nowo_manual_kit.device_views.breakpoint'];
        yield 'unknown device key' => [['device_views' => ['devices' => ['tablet']]], 'Unrecognized option "devices" under "nowo_manual_kit.device_views"'];
        yield 'deadline below timeout' => [['machine_translation' => ['timeout' => 60, 'max_duration' => 30]], '"nowo_manual_kit.machine_translation.max_duration" must be greater than or equal to "timeout".'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidValuesAreRejectedWithThePathAndTheAllowedValues(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        (new Processor())->processConfiguration(new Configuration(), [$config]);
    }
}
