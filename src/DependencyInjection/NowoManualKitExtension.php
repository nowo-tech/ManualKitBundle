<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\DependencyInjection;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Nowo\ManualKitBundle\Audience\AudienceManifestValidator;
use Nowo\ManualKitBundle\Audience\ManualAudiences;
use Nowo\ManualKitBundle\CacheWarmer\AudienceCacheWarmer;
use Nowo\ManualKitBundle\Catalog\ManualCatalog;
use Nowo\ManualKitBundle\Redirect\ChapterRedirectMap;
use Nowo\ManualKitBundle\Redirect\RedirectMapCompiler;
use Nowo\ManualKitBundle\Redirect\RedirectMapLoader;
use Nowo\ManualKitBundle\Render\DeviceViews;
use Nowo\ManualKitBundle\Render\ManualRenderer;
use Nowo\ManualKitBundle\Settings\EndpointPolicy;
use Nowo\ManualKitBundle\Settings\FallbackManualKitConfigProvider;
use Nowo\ManualKitBundle\Settings\ManualKitConfig;
use Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface;
use Nowo\ManualKitBundle\Settings\ManualKitConfigResolver;
use Nowo\ManualKitBundle\Settings\ManualKitSettingsSection;
use Nowo\ManualKitBundle\Translation\DeepLTranslator;
use Nowo\ManualKitBundle\Translation\LibreTranslateTranslator;
use Nowo\ManualKitBundle\Translation\MachineTranslatorInterface;
use Nowo\ManualKitBundle\Translation\MarkdownTranslator;
use Nowo\ManualKitBundle\Translation\UiGlossary;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_string;
use function json_encode;
use function sprintf;

/**
 * Loads `nowo_manual_kit` into `nowo_manual_kit.*` container parameters and `Resources/config/services.php`, and
 * registers the `nowo_manual_kit` asset package for the files `assets:install` publishes (REQ-ASSETS-004).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class NowoManualKitExtension extends Extension implements PrependExtensionInterface
{
    /** Directory `assets:install` creates for this bundle (public/bundles/nowomanualkit). */
    public const string ASSETS_BASE_PATH = '/bundles/nowomanualkit';

    /**
     * Registers `framework.assets.packages.nowo_manual_kit` so templates use `asset('css/manual.css', 'nowo_manual_kit')`.
     */
    public function prepend(ContainerBuilder $container): void
    {
        if (!$container->hasExtension('framework')) {
            return;
        }

        $container->prependExtensionConfig('framework', [
            'assets' => [
                'packages' => [
                    Configuration::ALIAS => ['base_path' => self::ASSETS_BASE_PATH],
                ],
            ],
        ]);
    }

    /**
     * @param array<array<string, mixed>> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array{directory: string, source_locale: string, locales: list<string>, role: string, admin_role: string|null, audiences: array<string, string>, default_audience: string, default_firewalls: list<string>, roots: array<string, array{audiences: list<string>, role: string, home: string, firewalls: list<string>}>, docs_url: string, in_app: bool, template: string, layout: string, groups: list<array{key: string, label: string|null, translation_domain: string}>, redirects: array<string, string>, device_views: array{enabled: bool, breakpoint: int, image_suffix: string}, standalone_lightbox: bool, search: array{fallback_locales: list<string>}, cache: string, settings: array{instance_settings: bool}, machine_translation: array{provider: string, service: string, api_key: string, url: string, formality: string, languages: array<string, string>, allowed_hosts: list<string>, allow_http: bool, timeout: float|int, max_duration: float|int, glossary_domains: list<string>}} $config */
        $config = $this->processConfiguration(new Configuration(), $configs);
        // 1.13: admin_role and audiences.admin are one setting.
        $admin                                       = $this->adminAttribute($config['admin_role'], $config['audiences']);
        $config['admin_role']                        = $admin;
        $config['audiences'][ManualAudiences::ADMIN] = $admin;

        foreach ($config as $key => $value) {
            $container->setParameter(Configuration::ALIAS . '.' . $key, $value);
        }
        if ($config['locales'] === []) {
            $container->setParameter(Configuration::ALIAS . '.locales', '%kernel.enabled_locales%');
        }
        $this->validateFallbackLocales($config['search']['fallback_locales'], $config['source_locale'], $config['locales'], $container);
        $container->setParameter(Configuration::ALIAS . '.search.fallback_locales', $config['search']['fallback_locales']);

        new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'))->load('services.php');
        $container->getDefinition(ManualRenderer::class)->setArgument('$cache', new Reference($config['cache']));
        // 1.12: one immutable DeviceViews for the renderer and the controller.
        $container->getDefinition(DeviceViews::class)->setArguments([$config['device_views']['enabled'], $config['device_views']['breakpoint'], $config['device_views']['image_suffix']]);
        $this->loadRedirects($config['directory'], $config['redirects'], $container);
        $audiences = new ManualAudiences($config['audiences'], $config['default_audience'], $config['roots'], $config['role'], $config['default_firewalls']);
        $errors    = $audiences->configErrors();
        if ($errors !== []) {
            throw new InvalidConfigurationException('Invalid manual audiences: ' . implode(' ', $errors));
        }
        $container->getDefinition(ManualAudiences::class)->setArguments([$config['audiences'], $config['default_audience'], $config['roots'], $config['role'], $config['default_firewalls']]);
        $this->validateAudiences($config['directory'], $audiences, $container);

        $machine = $config['machine_translation'];
        $container->getDefinition(UiGlossary::class)
            ->setArgument('$translator', new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$domains', $machine['glossary_domains']);
        $this->registerConfigProvider($container, $config['settings']['instance_settings'], $machine);
        $logger   = new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $settings = new Reference(ManualKitConfigProviderInterface::class);
        // 1.16 (ZFI-M1): env-only guard of an endpoint that does not come from this configuration.
        $container->setDefinition('nowo_manual_kit.endpoint_policy', new Definition(EndpointPolicy::class, [$machine['url'], $machine['allowed_hosts'], $machine['allow_http']]));
        $endpoints = new Reference('nowo_manual_kit.endpoint_policy');
        // 1.16: the key, URL, timeouts and formality are read from the config port on every request (REQ-RUNTIME-004).
        $translator = match ($machine['provider']) {
            'deepl'          => new Definition(DeepLTranslator::class, ['$httpClient' => new Reference('http_client'), '$apiKey' => '', '$languages' => $machine['languages'], '$logger' => $logger, '$config' => $settings, '$endpoints' => $endpoints]),
            'libretranslate' => new Definition(LibreTranslateTranslator::class, ['$httpClient' => new Reference('http_client'), '$url' => '', '$languages' => $machine['languages'], '$logger' => $logger, '$config' => $settings, '$endpoints' => $endpoints]),
            default          => null,
        };
        if ($translator instanceof Definition) {
            $container->setDefinition('nowo_manual_kit.machine_translator', $translator);
        } elseif ($machine['provider'] === 'service') {
            // 1.9: the host's own MachineTranslatorInterface (translation gateway, another provider…).
            $container->setAlias('nowo_manual_kit.machine_translator', $machine['service']);
        }
        if ($container->has('nowo_manual_kit.machine_translator')) {
            $container->setAlias(MachineTranslatorInterface::class, 'nowo_manual_kit.machine_translator');
            $container->getDefinition(MarkdownTranslator::class)->setArgument('$translator', new Reference('nowo_manual_kit.machine_translator'));
        }
    }

    /**
     * 1.16 (REQ-RUNTIME-004): the runtime settings port. Default: the bundle configuration
     * ({@see FallbackManualKitConfigProvider}); with `settings.instance_settings: true`, the `manual_kit` Instance
     * Settings section over it ({@see ManualKitConfigResolver}), plus the section itself when NowoInstanceSettingsBundle
     * is registered. A host aliases {@see ManualKitConfigProviderInterface} to its own service to override both.
     *
     * @param array{api_key: string, url: string, formality: string, timeout: float|int, max_duration: float|int} $machine
     */
    private function registerConfigProvider(ContainerBuilder $container, bool $instanceSettings, array $machine): void
    {
        $container->setDefinition('nowo_manual_kit.config.fallbacks', new Definition(ManualKitConfig::class, [
            $machine['api_key'],
            $machine['url'],
            (float) $machine['timeout'],
            (float) $machine['max_duration'],
            $machine['formality'],
        ]));
        $fallbacks = new Reference('nowo_manual_kit.config.fallbacks');
        $container->setDefinition(FallbackManualKitConfigProvider::class, new Definition(FallbackManualKitConfigProvider::class, [$fallbacks]));
        $container->setAlias(ManualKitConfigProviderInterface::class, FallbackManualKitConfigProvider::class)->setPublic(true);
        if (!$instanceSettings) {
            return;
        }

        $container->setDefinition(ManualKitConfigResolver::class, new Definition(ManualKitConfigResolver::class, [new Reference(InstanceSettingsInterface::class), $fallbacks]));
        $container->setAlias(ManualKitConfigProviderInterface::class, ManualKitConfigResolver::class)->setPublic(true);
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
        if (is_array($bundles) && isset($bundles['NowoInstanceSettingsBundle'])) {
            $container->setDefinition(ManualKitSettingsSection::class, new Definition(ManualKitSettingsSection::class, [$fallbacks]))
                ->addTag('nowo_instance_settings.section');
        }
    }

    /**
     * 1.13: `admin_role` is an alias of `audiences.admin`: either one sets the `admin` audience (default ROLE_ADMIN);
     * both with different values is a build error (neither silently wins). The `admin_role` parameter keeps the value
     * in force.
     *
     * @param array<string, string> $audiences
     */
    private function adminAttribute(?string $alias, array $audiences): string
    {
        $explicit = $audiences[ManualAudiences::ADMIN] ?? null;
        if ($alias !== null && $explicit !== null && $alias !== $explicit) {
            throw new InvalidConfigurationException(sprintf('"nowo_manual_kit.admin_role" (%s) and "nowo_manual_kit.audiences.admin" (%s) disagree: set one of them (admin_role is an alias of audiences.admin).', json_encode($alias), json_encode($explicit)));
        }

        return $explicit ?? $alias ?? 'ROLE_ADMIN';
    }

    /**
     * 1.13: deny by default, at build time — an audience the manifest or a block names but the configuration does not
     * stops the container build. The files read are tracked, so a debug container is rebuilt when a chapter changes.
     * A `directory` built from an env var is checked at `cache:warmup` instead ({@see AudienceCacheWarmer}).
     */
    /**
     * 1.18: every `search.fallback_locales` entry is the source locale or a configured locale (`locales`, else
     * `kernel.enabled_locales`): a misspelt locale fails the build instead of silently searching the source again.
     *
     * @param list<string> $fallbacks
     * @param list<string> $locales
     */
    private function validateFallbackLocales(array $fallbacks, string $source, array $locales, ContainerBuilder $container): void
    {
        if ($locales === [] && $container->hasParameter('kernel.enabled_locales')) {
            $enabled = $container->getParameter('kernel.enabled_locales');
            $locales = is_array($enabled) ? array_values(array_filter($enabled, is_string(...))) : [];
        }
        $known   = [$source, ...$locales];
        $unknown = array_values(array_filter($fallbacks, static fn (string $locale): bool => !in_array($locale, $known, true)));
        if ($unknown !== []) {
            throw new InvalidConfigurationException(sprintf('Invalid "nowo_manual_kit.search.fallback_locales": %s is neither the source locale nor a configured locale (%s).', implode(', ', array_map(static fn (string $locale): string => '"' . $locale . '"', $unknown)), implode(', ', array_unique($known))));
        }
    }

    private function validateAudiences(string $directory, ManualAudiences $audiences, ContainerBuilder $container): void
    {
        $resolved = $this->staticDirectory($directory, $container);
        if ($resolved === null) {
            return;
        }
        $validated = AudienceManifestValidator::validate($resolved, $audiences);
        if (is_dir($resolved)) {
            $container->addResource(new DirectoryResource($resolved, '/\.md$/'));
        }
        foreach ($validated['files'] as $file) {
            $container->addResource(new FileResource($file));
        }
        if ($validated['errors'] !== []) {
            throw new InvalidConfigurationException('Unknown manual audiences (configure them in nowo_manual_kit.audiences): ' . implode(' ', $validated['errors']));
        }
    }

    /**
     * The manual directory when it is known while the container is built (no env var), else null.
     */
    private function staticDirectory(string $directory, ContainerBuilder $container): ?string
    {
        $resolved = $container->getParameterBag()->resolveValue($directory);
        $usedEnvs = [];
        $container->resolveEnvPlaceholders($resolved, true, $usedEnvs);

        return is_string($resolved) && $usedEnvs === [] ? $resolved : null;
    }

    /**
     * 1.11: compiles the redirect map (config + the manifest's `redirects:` file) once, here: an invalid entry, an
     * absolute URL or a cycle stops the container build; chains are collapsed. The files read are tracked so a debug
     * container is rebuilt when they change. A `directory` built from an env var cannot be read at build time: only
     * the inline map is used then.
     *
     * @param array<string, string> $inline
     */
    private function loadRedirects(string $directory, array $inline, ContainerBuilder $container): void
    {
        $resolved = $this->staticDirectory($directory, $container);
        $loaded   = ['rules' => $inline, 'files' => [], 'errors' => []];
        if ($resolved !== null) {
            $container->fileExists($resolved . '/' . ManualCatalog::MANIFEST);
            $loaded = RedirectMapLoader::load($inline, $resolved);
            foreach ($loaded['files'] as $file) {
                $container->addResource(new FileResource($file));
            }
        }
        $compiled = RedirectMapCompiler::compile($loaded['rules']);
        $errors   = [...$loaded['errors'], ...$compiled->errors];
        if ($errors !== []) {
            throw new InvalidConfigurationException('Invalid manual redirect map (nowo_manual_kit.redirects and the manifest redirects): ' . implode(' ', $errors));
        }

        $container->setParameter(Configuration::ALIAS . '.redirects', $compiled->rules);
        $container->getDefinition(ChapterRedirectMap::class)->setArguments([$compiled->rules, $compiled->chapters, $compiled->arrivals, $compiled->own]);
    }

    /**
     * Returns the `nowo_manual_kit` configuration alias.
     */
    public function getAlias(): string
    {
        return Configuration::ALIAS;
    }
}
