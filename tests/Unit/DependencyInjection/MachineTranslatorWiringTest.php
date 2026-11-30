<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\DependencyInjection;

use Nowo\ManualKitBundle\DependencyInjection\NowoManualKitExtension;
use Nowo\ManualKitBundle\Settings\FallbackManualKitConfigProvider;
use Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface;
use Nowo\ManualKitBundle\Settings\ManualKitConfigResolver;
use Nowo\ManualKitBundle\Settings\ManualKitSettingsSection;
use Nowo\ManualKitBundle\Translation\MachineTranslatorInterface;
use Nowo\ManualKitBundle\Translation\MarkdownTranslator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * 1.9: `machine_translation.provider: service` wires the host's MachineTranslatorInterface; the interface is aliased
 * to the configured provider.
 */
final class MachineTranslatorWiringTest extends TestCase
{
    public function testServiceProviderUsesTheHostService(): void
    {
        $container = $this->load(['provider' => 'service', 'service' => 'app.translation_gateway']);

        self::assertSame('app.translation_gateway', (string) $container->getAlias('nowo_manual_kit.machine_translator'));
        self::assertSame('nowo_manual_kit.machine_translator', (string) $container->getAlias(MachineTranslatorInterface::class));
        $argument = $container->getDefinition(MarkdownTranslator::class)->getArgument('$translator');
        self::assertInstanceOf(Reference::class, $argument);
        self::assertSame('nowo_manual_kit.machine_translator', (string) $argument);
    }

    public function testBuiltInProviderIsAliasedToo(): void
    {
        $container = $this->load(['provider' => 'deepl', 'api_key' => 'k:fx']);

        self::assertTrue($container->hasDefinition('nowo_manual_kit.machine_translator'));
        self::assertSame('nowo_manual_kit.machine_translator', (string) $container->getAlias(MachineTranslatorInterface::class));
    }

    public function testNoProviderNoTranslator(): void
    {
        $container = $this->load([]);

        self::assertFalse($container->has('nowo_manual_kit.machine_translator'));
        self::assertFalse($container->hasAlias(MachineTranslatorInterface::class));
        self::assertNull($container->getDefinition(MarkdownTranslator::class)->getArgument('$translator'));
    }

    /** 1.16 (REQ-RUNTIME-004): the translators read the config port; by default it serves the bundle configuration. */
    public function testTheConfigPortDefaultsToTheBundleConfiguration(): void
    {
        $container = $this->load(['provider' => 'deepl', 'api_key' => '%env(DEEPL_API_KEY)%', 'url' => 'https://deepl.example', 'timeout' => 5, 'max_duration' => 9, 'formality' => 'less']);

        self::assertSame(FallbackManualKitConfigProvider::class, (string) $container->getAlias(ManualKitConfigProviderInterface::class));
        self::assertSame(['%env(DEEPL_API_KEY)%', 'https://deepl.example', 5.0, 9.0, 'less'], $container->getDefinition('nowo_manual_kit.config.fallbacks')->getArguments());
        $config = $container->getDefinition('nowo_manual_kit.machine_translator')->getArgument('$config');
        self::assertInstanceOf(Reference::class, $config);
        self::assertSame(ManualKitConfigProviderInterface::class, (string) $config);
        self::assertFalse($container->hasDefinition(ManualKitConfigResolver::class));
        self::assertFalse($container->hasDefinition(ManualKitSettingsSection::class));
    }

    /** 1.16: the Instance Settings opt-in; the section only with NowoInstanceSettingsBundle registered. */
    public function testInstanceSettingsOptIn(): void
    {
        $container = $this->load(['provider' => 'libretranslate'], ['instance_settings' => true]);
        self::assertSame(ManualKitConfigResolver::class, (string) $container->getAlias(ManualKitConfigProviderInterface::class));
        self::assertFalse($container->hasDefinition(ManualKitSettingsSection::class));

        $container = $this->load(['provider' => 'deepl'], ['instance_settings' => true], ['NowoInstanceSettingsBundle' => 'Nowo\\InstanceSettingsBundle\\NowoInstanceSettingsBundle']);
        self::assertSame(ManualKitConfigResolver::class, (string) $container->getAlias(ManualKitConfigProviderInterface::class));
        self::assertTrue($container->getDefinition(ManualKitSettingsSection::class)->hasTag('nowo_instance_settings.section'));
    }

    /**
     * @param array<string, mixed> $machine
     * @param array<string, mixed> $settings
     * @param array<string, string>|null $bundles kernel.bundles
     */
    private function load(array $machine, array $settings = [], ?array $bundles = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', '/app');
        $container->setParameter('kernel.enabled_locales', ['en']);
        if ($bundles !== null) {
            $container->setParameter('kernel.bundles', $bundles);
        }
        new NowoManualKitExtension()->load([['directory' => '/app/manual', 'settings' => $settings, 'machine_translation' => $machine]], $container);

        return $container;
    }
}
