<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Render;

use Nowo\ManualKitBundle\Audience\ManualRoot;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Routing\ManualLinkContext;

/**
 * 1.6: what {@see ManualRenderer} needs to rewrite the links of one chapter — which chapters the viewer may read,
 * the chapters by slug (for their routes in the tree), the manual files by docs-root path and the chapter itself.
 *
 * @internal
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class LinkContext
{
    /**
     * @param array<string, bool> $visible chapter slug => readable by this viewer
     * @param array<string, ManualChapter> $chapters chapter slug => chapter
     * @param array<string, string> $files `manual/guide/install.md` => slug (manual chapters, not external files)
     * @param ManualRoot $root 1.13: the root the chapter is rendered in (route names)
     * @param ManualLinkContext|null $links 1.20: the prefix every generated link carries (null: none)
     */
    public function __construct(
        public array $visible,
        public array $chapters,
        public array $files,
        public ManualChapter $chapter,
        public ManualRoot $root = new ManualRoot(ManualRoot::DEFAULT, ['member', 'admin']),
        public ?ManualLinkContext $links = null,
    ) {
    }
}
