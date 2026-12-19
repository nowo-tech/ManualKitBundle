<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Search;

use Nowo\ManualKitBundle\Audience\ManualAudiences;
use Nowo\ManualKitBundle\Audience\ManualReader;
use Nowo\ManualKitBundle\Audience\ManualReaderResolver;
use Nowo\ManualKitBundle\Audience\ManualReaderResolverInterface;
use Nowo\ManualKitBundle\Audience\ManualRoot;
use Nowo\ManualKitBundle\Audience\ManualRootResolver;
use Nowo\ManualKitBundle\Catalog\ManualCatalogInterface;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Render\DeviceViews;
use Nowo\ManualKitBundle\Render\ManualRendererInterface;
use Nowo\ManualKitBundle\Render\ReaderRendering;
use Nowo\ManualKitBundle\Routing\ManualRoutes;
use Nowo\ManualKitBundle\Security\ManualAccessInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function array_slice;
use function count;
use function trim;

/**
 * The manual search (1.15; the matching of {@see ManualSearchProvider} since 1.6): the chapters and their h2–h4
 * sections whose title or tags match ({@see ManualSearchText}) one of the query texts, among those the reader of the
 * request may open, in the request locale. Chapter titles first, then sections in manual order. 1.18: then the same for
 * each locale of `search.fallback_locales` ({@see ManualSearchChapters}), one hit per chapter and section (the request
 * locale's first), each carrying the language of its text. Nested chapters are
 * titled with their parents ("Parent › Child"); a hit in a device view links to `?device=<view>#<section>`.
 *
 * Usable without SearchKit, for the manual's own search box: search() adds the alternatives of the optional
 * {@see ManualSynonymsInterface}. SearchKit's header group passes the alternatives the engine already built (find()).
 * Synonyms only widen what matches: the root of the request, the reader's audiences, the host's per-chapter rule and
 * the blocks the reader may see decide what is listed, exactly as without them.
 *
 * Stateless (FrankenPHP worker mode): the reader, the root and the locale are resolved from the request on every call.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ManualSearch
{
    /** Most query texts matched per search (the text and its alternatives). */
    public const int MAX_TEXTS = 25;

    /**
     * Receives the services used to search the manual chapters the current reader may open.
     */
    public function __construct(
        private ManualCatalogInterface $catalog,
        private ManualRendererInterface $renderer,
        private ManualAccessInterface $access,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private RequestStack $requests,
        private ManualAudiences $audiences = new ManualAudiences(),
        private ?ManualReaderResolverInterface $readers = null,
        private ManualRootResolver $roots = new ManualRootResolver(),
        private ?ManualSynonymsInterface $synonyms = null,
        private ?ManualSearchChapters $chapters = null,
    ) {
    }

    /**
     * The manual's own search: the text and, when a {@see ManualSynonymsInterface} is wired, its alternatives in the
     * request locale.
     *
     * @param string $text The text as typed
     * @param int $limit Most hits returned
     *
     * @return ManualSearchResult|null Null when nothing matched or the request has no reader
     */
    public function search(string $text, int $limit): ?ManualSearchResult
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $alternatives = $this->synonyms?->alternatives($text, $this->requests->getCurrentRequest()?->getLocale()) ?? [];

        return $this->find([$text, ...$alternatives], $limit);
    }

    /**
     * The chapters and sections matching any of the texts.
     *
     * @param list<string> $texts The text first, then its alternatives (at most MAX_TEXTS are used)
     * @param int $limit Most hits returned
     *
     * @return ManualSearchResult|null Null when nothing matched or the request has no reader
     */
    public function find(array $texts, int $limit): ?ManualSearchResult
    {
        $words   = ManualSearchText::words(array_slice($texts, 0, self::MAX_TEXTS));
        $request = $this->requests->getCurrentRequest();
        $root    = $this->roots->resolve($request);
        $reader  = $root instanceof ManualRoot ? ($this->readers ?? new ManualReaderResolver($this->access, $this->audiences))->reader($root) : null;
        if ($words === [] || !$root instanceof ManualRoot || !$reader instanceof ManualReader) {
            return null;
        }
        $locale = $request?->getLocale();

        // 1.18: per rank (0 = the request locale, then each of search.fallback_locales), chapter titles then sections.
        /** @var array<int, array{0: list<ManualSearchHit>, 1: list<ManualSearchHit>}> $ranks */
        $ranks = [];
        /** @var array<string, int> $seen the rank of each URL (chapter, chapter#section) already found */
        $seen = [];
        // 1.13 / 1.9: the chapters of the root the reader may open (audience, then the host rule), per locale (1.18).
        foreach (($this->chapters ?? new ManualSearchChapters($this->catalog, $this->access, $this->audiences))->readable($reader, $locale) as $entry) {
            $chapter = $entry->chapter;
            $url     = ManualRoutes::generate($this->urls, $chapter, [], $root);
            // 1.6: a nested chapter reads "Parent › Child" (its own title and tags are what match).
            $title = $chapter->trailTitle();
            $ranks[$entry->rank] ??= [[], []];
            if (ManualSearchText::matchesWords($words, $chapter->title, $chapter->tags) && $this->unseen($seen, $url, $entry->rank)) {
                $ranks[$entry->rank][0][] = new ManualSearchHit($title, $url, $this->groupLabel($chapter), 'tabler:book', false, $chapter->locale, $entry->fallback);
            }
            $rendered = ReaderRendering::render($this->renderer, $chapter, $reader);
            foreach ($rendered->toc as $item) {
                if (ManualSearchText::matchesWords($words, $item['text'], $item['tags'])) {
                    // 1.12: a section of one view (desktop / phone) opens that view.
                    $target = (isset($item['device']) && DeviceViews::isDevice($item['device']) ? ManualRoutes::generate($this->urls, $chapter, [DeviceViews::QUERY => $item['device']], $root) : $url) . '#' . $item['id'];
                    if ($this->unseen($seen, $target, $entry->rank)) {
                        $ranks[$entry->rank][1][] = new ManualSearchHit($item['text'], $target, $title, 'tabler:section', true, $chapter->locale, $entry->fallback);
                    }
                }
            }
        }
        $all = [];
        foreach ($ranks as [$chapters, $sections]) {
            $all = [...$all, ...$chapters, ...$sections];
        }

        return $all === [] ? null : new ManualSearchResult(array_slice($all, 0, $limit), count($all));
    }

    /**
     * 1.18: whether a URL was not found in a better rank — one hit per chapter and per section, the request locale's
     * first. Hits of the same rank are never merged (the 1.17 list, unchanged without fallback locales).
     *
     * @param array<string, int> $seen
     */
    private function unseen(array &$seen, string $url, int $rank): bool
    {
        if (isset($seen[$url]) && $seen[$url] < $rank) {
            return false;
        }
        $seen[$url] ??= $rank;

        return true;
    }

    private function groupLabel(ManualChapter $chapter): string
    {
        return $this->translator->trans('title', [], 'NowoManualKitBundle') . ' · ' . $this->translator->trans('group.' . $chapter->group, [], 'NowoManualKitBundle');
    }
}
