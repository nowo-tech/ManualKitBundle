<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle;

use Nowo\ManualKitBundle\DependencyInjection\Compiler\MachineTranslatorPass;
use Nowo\ManualKitBundle\DependencyInjection\Compiler\ManualSynonymsPass;
use Nowo\ManualKitBundle\DependencyInjection\Compiler\ReaderAwareRendererPass;
use Nowo\ManualKitBundle\DependencyInjection\Compiler\TwigPathsPass;
use Nowo\ManualKitBundle\DependencyInjection\NowoManualKitExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * In-app product manual from `docs/manual` Markdown: translations per locale with stable anchors, audiences that fail
 * closed, figures with a lightbox and search tags; see docs/USAGE.md.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class NowoManualKitBundle extends Bundle
{
    /** Translation domain of the bundle messages (1.16: also the `manual_kit` settings section). */
    public const string TRANSLATION_DOMAIN = 'NowoManualKitBundle';

    /**
     * Registers the Twig template paths compiler pass, (1.9) the machine translator service check, (1.13) the
     * reader-aware renderer check of manual roots and (1.15) the SearchKit synonyms of the manual search.
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new TwigPathsPass());
        $container->addCompilerPass(new MachineTranslatorPass());
        // 1.13: a renderer without renderFor() cannot serve another manual root.
        $container->addCompilerPass(new ReaderAwareRendererPass());
        // 1.15: SearchKit's synonyms for the manual's own search, when installed and on.
        $container->addCompilerPass(new ManualSynonymsPass());
    }

    /**
     * Returns the bundle extension (alias `nowo_manual_kit`).
     */
    public function getContainerExtension(): ExtensionInterface
    {
        if (!$this->extension instanceof ExtensionInterface) {
            // @igor-ignore - Symfony bundle extension lazy-init at boot; not request state
            $this->extension = new NowoManualKitExtension();
        }

        return $this->extension;
    }
}
