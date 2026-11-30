<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

/**
 * Source of the runtime settings of the bundle (1.16, REQ-RUNTIME-004): the machine translation key, endpoint,
 * timeouts and DeepL register.
 *
 * The bundle asks it on every provider request, never once at container build, so a value changed in the database is
 * used by the next request without a rebuild or a worker restart. The default implementation is
 * {@see FallbackManualKitConfigProvider} (the bundle configuration, typically `%env()%`); with
 * `nowo_manual_kit.settings.instance_settings: true` it is {@see ManualKitConfigResolver} (the `manual_kit` Instance
 * Settings section over the bundle configuration). A host serves the settings from its own store by aliasing this
 * interface to its service. Every value is validated and clamped by the bundle ({@see MachineTranslationSettings}):
 * an implementation is never trusted.
 *
 * Implementations are called once per provider request: keep them stateless, or reset any memo per request /
 * message (FrankenPHP worker mode, REQ-RUNTIME-002).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface ManualKitConfigProviderInterface
{
    /**
     * Effective settings for a provider request happening now.
     */
    public function current(): ManualKitConfig;
}
