<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

/**
 * The env-style settings of the bundle, declared in code (1.16, REQ-RUNTIME-004 rule 5): the same list as the
 * "Runtime settings" table of docs/CONFIGURATION.md, so a host can build its settings screen or seed values without
 * knowing the bundle.
 *
 * `env_only` settings are compile-time wiring (they choose services or are read while the container is built): they
 * come from the bundle configuration only and no provider can change them. The others are served at runtime by
 * {@see ManualKitConfigProviderInterface}; `field` is their name in the `manual_kit` Instance Settings section.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class ManualKitSettings
{
    /** Instance Settings section of the runtime settings (keys `manual_kit.<field>`). */
    public const string INSTANCE_SETTINGS_SECTION = 'manual_kit';

    /** Default idle timeout of a provider request, in seconds. */
    public const float DEFAULT_TIMEOUT = 30.0;

    /** Default hard deadline of a provider request, in seconds. */
    public const float DEFAULT_MAX_DURATION = 120.0;

    /** Smallest timeout / deadline a provider value is clamped to, in seconds. */
    public const float MIN_SECONDS = 1.0;

    /** Largest idle timeout a provider value is clamped to, in seconds. */
    public const float MAX_TIMEOUT = 600.0;

    /** Largest hard deadline a provider value is clamped to, in seconds. */
    public const float MAX_DURATION = 3600.0;

    /** Longest accepted API key. */
    public const int MAX_API_KEY_LENGTH = 512;

    /** Longest accepted endpoint URL. */
    public const int MAX_URL_LENGTH = 2048;

    /** Accepted DeepL registers. */
    public const array FORMALITIES = ['default', 'less', 'more'];

    /**
     * Configuration key (under `nowo_manual_kit`) => declaration.
     *
     * @var array<string, array{type: 'bool'|'enum'|'float'|'list'|'string', default: bool|float|list<string>|string, secret: bool, env_only: bool, env: string|null, field: string|null}>
     */
    public const array SETTINGS = [
        'directory'                         => ['type' => 'string', 'default' => '%kernel.project_dir%/docs/manual', 'secret' => false, 'env_only' => true, 'env' => null, 'field' => null],
        'docs_url'                          => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'env' => null, 'field' => null],
        'machine_translation.provider'      => ['type' => 'enum', 'default' => 'none', 'secret' => false, 'env_only' => true, 'env' => null, 'field' => null],
        'machine_translation.service'       => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'env' => null, 'field' => null],
        'machine_translation.allowed_hosts' => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'env' => null, 'field' => null],
        'machine_translation.allow_http'    => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'env' => null, 'field' => null],
        'machine_translation.api_key'       => ['type' => 'string', 'default' => '', 'secret' => true, 'env_only' => false, 'env' => 'DEEPL_API_KEY', 'field' => 'api_key'],
        'machine_translation.url'           => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => false, 'env' => 'MANUAL_KIT_MACHINE_TRANSLATION_URL', 'field' => 'url'],
        'machine_translation.timeout'       => ['type' => 'float', 'default' => self::DEFAULT_TIMEOUT, 'secret' => false, 'env_only' => false, 'env' => 'MANUAL_KIT_MACHINE_TRANSLATION_TIMEOUT', 'field' => 'timeout'],
        'machine_translation.max_duration'  => ['type' => 'float', 'default' => self::DEFAULT_MAX_DURATION, 'secret' => false, 'env_only' => false, 'env' => 'MANUAL_KIT_MACHINE_TRANSLATION_MAX_DURATION', 'field' => 'max_duration'],
        'machine_translation.formality'     => ['type' => 'enum', 'default' => 'default', 'secret' => false, 'env_only' => false, 'env' => 'MANUAL_KIT_MACHINE_TRANSLATION_FORMALITY', 'field' => 'formality'],
    ];
}
