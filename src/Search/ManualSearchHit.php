<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Search;

/**
 * One row of a manual search (1.15): a chapter or one of its sections the reader may open. 1.18: with the language of
 * its text.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ManualSearchHit
{
    /**
     * @param string $title Chapter title ("Parent › Child" when nested) or section heading
     * @param string $url Chapter URL, with `#<section>` (and `?device=` for a device view) for a section
     * @param string $subtitle "Manual · <group>" for a chapter, the chapter title for a section
     * @param string $icon UX Icons name (`tabler:book`, `tabler:section`)
     * @param bool $section Whether the hit is a section
     * @param string|null $locale 1.18: the language of the matched text (the chapter's `locale`: a source-locale file for
     *                            an untranslated chapter), null for a hit built without it
     * @param bool $fallback 1.18: whether that language is not the request's (only with `search.fallback_locales`): mark
     *                       it in the result list, e.g. with a small locale badge
     */
    public function __construct(
        public string $title,
        public string $url,
        public string $subtitle,
        public string $icon,
        public bool $section,
        public ?string $locale = null,
        public bool $fallback = false,
    ) {
    }
}
