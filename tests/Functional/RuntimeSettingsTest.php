<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Functional;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Nowo\ManualKitBundle\Settings\InvalidManualKitConfigException;
use Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface;
use Nowo\ManualKitBundle\Settings\ManualKitConfigResolver;
use Nowo\ManualKitBundle\Settings\ManualKitSettingsSection;
use Nowo\ManualKitBundle\Tests\Support\EchoTranslationResponses;
use Nowo\ManualKitBundle\Tests\Support\HostManualKitConfigProvider;
use Nowo\ManualKitBundle\Tests\Support\InMemoryInstanceSettings;
use Nowo\ManualKitBundle\Tests\Support\StaticHostResolver;
use Nowo\ManualKitBundle\Tests\Support\TestKernel;
use Nowo\ManualKitBundle\Translation\MachineTranslatorInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * 1.16 (REQ-RUNTIME-004) in a booted kernel: the translator asks the config port on every request, so a value saved
 * in Instance Settings is used by the next request without a container rebuild; a host replaces the port by alias.
 */
final class RuntimeSettingsTest extends TestCase
{
    public function testInstanceSettingsValuesApplyWithoutARebuild(): void
    {
        // No key in the configuration: allowed with the opt-in, the key is stored in Instance Settings.
        $kernel = new TestKernel(['settings' => ['instance_settings' => true], 'machine_translation' => ['provider' => 'deepl', 'formality' => 'more']]);
        $kernel->boot();

        try {
            $container = $kernel->getContainer();
            self::assertInstanceOf(ManualKitConfigResolver::class, $container->get(ManualKitConfigProviderInterface::class));
            self::assertFalse($container->has(ManualKitSettingsSection::class), 'no section without NowoInstanceSettingsBundle');
            $store = $container->get(InstanceSettingsInterface::class);
            self::assertInstanceOf(InMemoryInstanceSettings::class, $store);
            $translator = $container->get('nowo_manual_kit.machine_translator');
            self::assertInstanceOf(MachineTranslatorInterface::class, $translator);

            try {
                $translator->translate(['Hello'], 'en', 'es');
                self::fail('Without a key the request must not be sent.');
            } catch (InvalidManualKitConfigException $e) {
                self::assertSame('machine_translation.api_key', $e->setting);
            }
            self::assertSame([], self::responses($container)->requests, 'fail closed: nothing sent');

            $store->secrets['manual_kit.api_key'] = 'first-key:fx';
            $translator->translate(['Hello'], 'en', 'es');
            $store->secrets['manual_kit.api_key']  = 'second-key';
            $store->values['manual_kit.url']       = 'https://api.deepl.com';
            $store->values['manual_kit.timeout']   = 3;
            $store->values['manual_kit.formality'] = 'less';
            $translator->translate(['Hello'], 'en', 'es');

            $requests = self::responses($container)->requests;
            self::assertCount(2, $requests);
            self::assertSame('https://api-free.deepl.com/v2/translate', $requests[0]['url']);
            self::assertSame('Authorization: DeepL-Auth-Key first-key:fx', $requests[0]['authorization']);
            self::assertSame('prefer_more', $requests[0]['body']['formality']);
            self::assertSame('https://api.deepl.com/v2/translate', $requests[1]['url']);
            self::assertSame(['api.deepl.com' => StaticHostResolver::ADDRESS], $requests[1]['resolve'], 'the checked address is pinned');
            self::assertSame([], $requests[0]['resolve'], 'the built-in endpoint is trusted');
            self::assertSame(0, $requests[1]['max_redirects']);

            // ZFI-M1: a stored URL elsewhere never receives the key.
            $store->values['manual_kit.url'] = 'https://attacker.example';
            try {
                $translator->translate(['Hello'], 'en', 'es');
                self::fail('A stored URL outside DeepL must be refused.');
            } catch (InvalidManualKitConfigException $e) {
                self::assertSame('machine_translation.url', $e->setting);
                self::assertStringNotContainsString('second-key', $e->getMessage());
            }
            self::assertCount(2, self::responses($container)->requests, 'nothing sent to the stored host');
            self::assertSame('Authorization: DeepL-Auth-Key second-key', $requests[1]['authorization']);
            self::assertSame('prefer_less', $requests[1]['body']['formality']);
            self::assertSame(3.0, $requests[1]['timeout']);
        } finally {
            $kernel->shutdown();
        }
    }

    public function testAHostProviderReplacesThePortByAlias(): void
    {
        $kernel = new TestKernel(['machine_translation' => ['provider' => 'deepl', 'api_key' => 'config-key']], configProvider: HostManualKitConfigProvider::class);
        $kernel->boot();

        try {
            $container = $kernel->getContainer();
            self::assertInstanceOf(HostManualKitConfigProvider::class, $container->get(ManualKitConfigProviderInterface::class));
            $translator = $container->get('nowo_manual_kit.machine_translator');
            self::assertInstanceOf(MachineTranslatorInterface::class, $translator);
            $translator->translate(['Hello'], 'en', 'es');

            $request = self::responses($container)->requests[0];
            self::assertSame('Authorization: DeepL-Auth-Key host-key:fx', $request['authorization']);
            self::assertSame(7.0, $request['timeout']);
            self::assertSame(14.0, $request['max_duration']);
            self::assertSame('prefer_more', $request['body']['formality']);
        } finally {
            $kernel->shutdown();
        }
    }

    public function testLibreTranslateUrlFromInstanceSettings(): void
    {
        $kernel = new TestKernel(['settings' => ['instance_settings' => true], 'machine_translation' => ['provider' => 'libretranslate', 'allowed_hosts' => ['libretranslate'], 'allow_http' => true]]);
        $kernel->boot();

        try {
            $container = $kernel->getContainer();
            $store     = $container->get(InstanceSettingsInterface::class);
            self::assertInstanceOf(InMemoryInstanceSettings::class, $store);
            $translator = $container->get('nowo_manual_kit.machine_translator');
            self::assertInstanceOf(MachineTranslatorInterface::class, $translator);

            $store->values['manual_kit.url'] = 'http://libre.other:5000';
            try {
                $translator->translate(['Hello'], 'en', 'es');
                self::fail('A host outside allowed_hosts must be refused.');
            } catch (InvalidManualKitConfigException $e) {
                self::assertStringContainsString('allowed_hosts', $e->getMessage());
            }

            $store->values['manual_kit.url'] = 'http://libretranslate:5000';
            self::assertSame(['[es] Hello'], $translator->translate(['Hello'], 'en', 'es'));
            self::assertSame('http://libretranslate:5000/translate', self::responses($container)->requests[0]['url']);
            self::assertSame(['libretranslate' => StaticHostResolver::ADDRESS], self::responses($container)->requests[0]['resolve']);
        } finally {
            $kernel->shutdown();
        }
    }

    private static function responses(object $container): EchoTranslationResponses
    {
        self::assertInstanceOf(ContainerInterface::class, $container);
        $responses = $container->get('test.translation_responses');
        self::assertInstanceOf(EchoTranslationResponses::class, $responses);

        return $responses;
    }
}
