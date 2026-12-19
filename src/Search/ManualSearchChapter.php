<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Search;

use Nowo\ManualKitBundle\Model\ManualChapter;

/**
 * 1.18: one chapter a search may look in, in one of the locales it searches ({@see ManualSearchChapters}).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ManualSearchChapter
{
    /**
     * @param ManualChapter $chapter The chapter, resolved for the locale searched (its `locale` is the language of its text)
     * @param int $rank 0 for the request locale, then 1, 2… in the order of `search.fallback_locales`: lower ranks first
     * @param bool $fallback Whether its text is in another language than the request (only with `search.fallback_locales`)
     */
    public function __construct(
        public ManualChapter $chapter,
        public int $rank,
        public bool $fallback,
    ) {
    }

    /**
     * The language of the chapter's text (a source-locale file for an untranslated chapter).
     */
    public function locale(): string
    {
        return $this->chapter->locale;
    }
}
