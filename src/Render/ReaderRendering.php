<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Render;

use LogicException;
use Nowo\ManualKitBundle\Audience\ManualAudiences;
use Nowo\ManualKitBundle\Audience\ManualReader;
use Nowo\ManualKitBundle\Audience\ManualRoot;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Model\RenderedManualChapter;
use Nowo\ManualKitBundle\Routing\ManualLinkContext;

/**
 * 1.13: renders a chapter for a reader with whatever renderer is aliased — {@see ReaderAwareManualRendererInterface}
 * when it implements it; else the 1.12 call (`admin` held or not), only in the default root. A 1.12 renderer is never
 * used for another root (audit MK113-M1; the container build already refuses it, this is the runtime guard).
 * 1.20: a page with a link context goes through {@see LinkContextAwareManualRendererInterface}; a renderer without it
 * is refused rather than called without the context (its links and cache would ignore the section).
 *
 * @internal
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class ReaderRendering
{
    /**
     * The chapter rendered for the reader (1.20: under the link context, null for none).
     */
    public static function render(ManualRendererInterface $renderer, ManualChapter $chapter, ManualReader $reader, ?ManualLinkContext $links = null): RenderedManualChapter
    {
        if ($links instanceof ManualLinkContext) {
            if (!$renderer instanceof LinkContextAwareManualRendererInterface) {
                throw new LogicException('The manual renderer does not implement ' . LinkContextAwareManualRendererInterface::class . ': it cannot render the chapters under the link context "' . $links->prefix . '".');
            }

            return $renderer->renderInContext($chapter, $reader, $links);
        }
        if ($renderer instanceof ReaderAwareManualRendererInterface) {
            return $renderer->renderFor($chapter, $reader);
        }
        if ($reader->root !== ManualRoot::DEFAULT) {
            throw new LogicException('The manual renderer does not implement ' . ReaderAwareManualRendererInterface::class . ': it cannot render the chapters of the root "' . $reader->root . '".');
        }

        return $renderer->render($chapter, $reader->has(ManualAudiences::ADMIN));
    }
}
