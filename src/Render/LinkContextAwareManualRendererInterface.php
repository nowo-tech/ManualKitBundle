<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Render;

use Nowo\ManualKitBundle\Audience\ManualReader;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Model\RenderedManualChapter;
use Nowo\ManualKitBundle\Routing\ManualLinkContext;

/**
 * 1.20 port: renders a chapter for one reader under one link context ({@see ManualLinkContext}: the path prefix of the
 * section the page is opened from). The default {@see ManualRenderer} implements it; the bundle calls it whenever a
 * request has a link context. A replacement must put the context's prefix in every link it generates and keep one
 * rendering (and cache entry) per context: a chapter rendered under one prefix must never be served under another.
 * With a null context it must render exactly as {@see ReaderAwareManualRendererInterface::renderFor()}.
 */
interface LinkContextAwareManualRendererInterface extends ReaderAwareManualRendererInterface
{
    /**
     * Renders a chapter for this reader under this link context (null: none).
     */
    public function renderInContext(ManualChapter $chapter, ManualReader $reader, ?ManualLinkContext $links): RenderedManualChapter;
}
