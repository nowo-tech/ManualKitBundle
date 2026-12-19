<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Catalog;

use Nowo\ManualKitBundle\Model\ManualChapter;

/**
 * 1.18: an optional port next to {@see ManualCatalogInterface}: the chapters of several locales from one read of the
 * manual's index. The search with `search.fallback_locales` uses it, so an extra locale never adds a read of the index
 * (the manifest, or the query of a database-backed catalog): implement it with one read (`WHERE locale IN (…)`) on a
 * catalog of your own. Without it, the search calls {@see ManualCatalogInterface::all()} once per locale.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface MultiLocaleManualCatalogInterface
{
    /**
     * The chapters of each locale, as {@see ManualCatalogInterface::all()} returns them for it, from one read of the
     * index.
     *
     * @param list<string|null> $locales
     *
     * @return list<list<ManualChapter>> One list per locale, in the order of `$locales`
     */
    public function allIn(array $locales): array;
}
