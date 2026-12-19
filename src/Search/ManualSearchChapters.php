<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Search;

use Nowo\ManualKitBundle\Audience\ManualAudiences;
use Nowo\ManualKitBundle\Audience\ManualReader;
use Nowo\ManualKitBundle\Catalog\ManualCatalogInterface;
use Nowo\ManualKitBundle\Catalog\MultiLocaleManualCatalogInterface;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Security\ManualAccessInterface;
use Nowo\ManualKitBundle\Security\ReadableChapters;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function in_array;

/**
 * 1.18: the chapters a search looks in for one reader — the manual search ({@see ManualSearch}) and a retriever of the
 * host application (for example the one behind an "ask the manual" assistant) use the same list, so both read exactly
 * what the chapter pages let the reader open.
 *
 * The request locale comes first (rank 0, each chapter falling back to the source file as on its page), then each locale
 * of `search.fallback_locales` in order (rank 1, 2…). The access rules are the same in every locale: the reader's
 * audiences ({@see ManualAudiences::canSee()}) and the host's per-chapter rule ({@see ManualAccessInterface}, a refused
 * parent refusing its children) are decided once per chapter, on its request-locale copy, and a fallback copy is only
 * listed when that copy is readable. A fallback copy that is the same file as the one already listed (an untranslated
 * chapter) is left out.
 *
 * Cost: one read of the catalog for all the locales ({@see MultiLocaleManualCatalogInterface::allIn()}; a catalog
 * without it is read once per locale) and the host's per-chapter rule once per chapter, whatever the number of fallback
 * locales. Without fallback locales the list is the 1.17 one (one `all()`). Stateless (FrankenPHP worker mode): the
 * reader and the locale are arguments of every call.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ManualSearchChapters
{
    /**
     * @param list<string> $fallbackLocales `search.fallback_locales`: the locales searched after the request locale
     */
    public function __construct(
        private ManualCatalogInterface $catalog,
        private ManualAccessInterface $access,
        private ManualAudiences $audiences = new ManualAudiences(),
        private array $fallbackLocales = [],
    ) {
    }

    /**
     * The locales searched after the request locale (`search.fallback_locales`).
     *
     * @return list<string>
     */
    public function fallbackLocales(): array
    {
        return $this->fallbackLocales;
    }

    /**
     * The chapters the reader may open, request locale first, then the fallback locales.
     *
     * @param ManualReader $reader The reader of the request's root
     * @param string|null $locale The request locale (null: the source locale)
     *
     * @return list<ManualSearchChapter>
     */
    public function readable(ManualReader $reader, ?string $locale): array
    {
        if ($this->fallbackLocales === []) {
            return array_map(static fn (ManualChapter $chapter): ManualSearchChapter => new ManualSearchChapter($chapter, 0, false), $this->decided($this->catalog->all($locale), $reader));
        }
        $requestLocale = $locale ?? $this->catalog->sourceLocale();
        $fallbacks     = array_values(array_filter($this->fallbackLocales, static fn (string $fallback): bool => $fallback !== $requestLocale));
        $lists         = $this->lists([$locale, ...$fallbacks]);
        $found         = [];
        /** @var array<string, list<string>> $listed the files listed per readable slug */
        $listed = [];
        foreach ($this->decided($lists[0], $reader) as $chapter) {
            $listed[$chapter->slug] = [$chapter->path];
            $found[]                = new ManualSearchChapter($chapter, 0, $chapter->locale !== $requestLocale);
        }
        foreach ($lists as $rank => $chapters) {
            foreach ($rank === 0 ? [] : $chapters as $chapter) {
                // Same rule in every locale: only a chapter readable in the request locale, never the same file twice.
                if (!isset($listed[$chapter->slug]) || in_array($chapter->path, $listed[$chapter->slug], true) || !$this->audiences->canSee($chapter, $reader)) {
                    continue;
                }
                $listed[$chapter->slug][] = $chapter->path;
                $found[]                  = new ManualSearchChapter($chapter, $rank, $chapter->locale !== $requestLocale);
            }
        }

        return $found;
    }

    /**
     * The chapters the reader may see by audience (1.13), then the host's per-chapter rule (1.9).
     *
     * @param list<ManualChapter> $chapters
     *
     * @return list<ManualChapter>
     */
    private function decided(array $chapters, ManualReader $reader): array
    {
        $visible = array_values(array_filter($chapters, fn (ManualChapter $chapter): bool => $this->audiences->canSee($chapter, $reader)));

        return ReadableChapters::filter($visible, $visible, $this->access);
    }

    /**
     * The chapters of each locale from one catalog read when the catalog can (one call per locale otherwise).
     *
     * @param non-empty-list<string|null> $locales
     *
     * @return non-empty-list<list<ManualChapter>>
     */
    private function lists(array $locales): array
    {
        if (count($locales) === 1) {
            return [$this->catalog->all($locales[0])];
        }
        if ($this->catalog instanceof MultiLocaleManualCatalogInterface) {
            $lists = $this->catalog->allIn($locales);

            return array_map(static fn (int $index): array => $lists[$index] ?? [], array_keys($locales));
        }

        return array_map(fn (?string $locale): array => $this->catalog->all($locale), $locales);
    }
}
