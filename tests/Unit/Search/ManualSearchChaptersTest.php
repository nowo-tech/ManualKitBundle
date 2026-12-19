<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\Search;

use Nowo\ManualKitBundle\Audience\ManualAudiences;
use Nowo\ManualKitBundle\Audience\ManualReader;
use Nowo\ManualKitBundle\Audience\ManualRoot;
use Nowo\ManualKitBundle\Catalog\ManualCatalogInterface;
use Nowo\ManualKitBundle\Catalog\MultiLocaleManualCatalogInterface;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Search\ManualSearchChapter;
use Nowo\ManualKitBundle\Search\ManualSearchChapters;
use Nowo\ManualKitBundle\Security\ManualAccessInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

use function array_map;
use function in_array;

/**
 * 1.18: the chapters a search looks in — request locale first, then search.fallback_locales — with the same access rules
 * in every locale and no catalog read or host rule call per extra locale.
 */
final class ManualSearchChaptersTest extends TestCase
{
    public function testWithoutFallbackLocalesTheRequestLocaleIsReadOnceAsIn117(): void
    {
        $catalog = $this->createMock(ManualCatalogInterface::class);
        $catalog->expects(self::once())->method('all')->with('es')->willReturn($this->chapters('es'));
        $access = $this->access(['admin']);

        $found = new ManualSearchChapters($catalog, $access)->readable($this->member(), 'es');

        self::assertSame([['README', 'es', 0, false], ['guide', 'en', 0, false]], $this->rows($found));
        self::assertSame([], new ManualSearchChapters($catalog, $access)->fallbackLocales());
    }

    /**
     * The "query count": one catalog read (allIn) for the request locale and two fallback locales, and the host's rule
     * once per chapter — the same calls as without fallback locales.
     */
    public function testFallbackLocalesShareOneCatalogReadAndOneAccessDecisionPerChapter(): void
    {
        $catalog = $this->createMockForIntersectionOfInterfaces([ManualCatalogInterface::class, MultiLocaleManualCatalogInterface::class]);
        $catalog->expects(self::never())->method('all');
        $catalog->expects(self::once())->method('allIn')->with(['es', 'en', 'fr'])->willReturn([$this->chapters('es'), $this->chapters('en'), $this->chapters('fr')]);
        $catalog->method('sourceLocale')->willReturn('en');
        $access = $this->createMock(ManualAccessInterface::class);
        $access->expects(self::exactly(3))->method('canReadChapter')->willReturnCallback(static fn (ManualChapter $chapter): bool => $chapter->slug !== 'secret');

        $found = new ManualSearchChapters($catalog, $access, new ManualAudiences(), ['es', 'en', 'fr'])->readable($this->member(), 'es');

        // guide has no Spanish file (served from the English source): its English copy is the same file, not listed twice;
        // the French one is another file. "secret" is refused in Spanish, so in every locale; "admin" is not for members.
        self::assertSame([
            ['README', 'es', 0, false],
            ['guide', 'en', 0, true],
            ['README', 'en', 1, true],
            ['README', 'fr', 2, true],
            ['guide', 'fr', 2, true],
        ], $this->rows($found));
    }

    public function testACatalogWithoutAllInIsReadOncePerLocaleAndAMissingRequestLocaleIsTheSource(): void
    {
        $catalog = $this->createMock(ManualCatalogInterface::class);
        $catalog->expects(self::exactly(2))->method('all')->willReturnCallback(fn (?string $locale): array => $this->chapters($locale ?? 'en'));
        $catalog->method('sourceLocale')->willReturn('en');

        $found = new ManualSearchChapters($catalog, $this->access([]), new ManualAudiences(), ['en', 'es'])->readable(new ManualReader(ManualRoot::DEFAULT, [ManualAudiences::MEMBER, ManualAudiences::ADMIN]), null);

        self::assertSame([['README', 'en', 0, false], ['guide', 'en', 0, false], ['admin', 'en', 0, false], ['secret', 'en', 0, false], ['README', 'es', 1, true]], $this->rows($found));
        self::assertSame(['en', 'es'], new ManualSearchChapters($catalog, $this->access([]), new ManualAudiences(), ['en', 'es'])->fallbackLocales());
    }

    public function testAMultiLocaleCatalogThatReturnsTooFewListsListsNothingMore(): void
    {
        /** @var ManualCatalogInterface&MultiLocaleManualCatalogInterface&Stub $catalog */
        $catalog = $this->createStubForIntersectionOfInterfaces([ManualCatalogInterface::class, MultiLocaleManualCatalogInterface::class]);
        $catalog->method('allIn')->willReturn([$this->chapters('es')]);
        $catalog->method('sourceLocale')->willReturn('en');

        self::assertCount(2, new ManualSearchChapters($catalog, $this->access(['secret']), new ManualAudiences(), ['en'])->readable($this->member(), 'es'));
    }

    /**
     * README is translated (es, fr), guide only in French, "admin" for administrators, "secret" refused by the host.
     *
     * @return list<ManualChapter>
     */
    private function chapters(string $locale): array
    {
        $file = static fn (string $slug, bool $translated): array => $translated && $locale !== 'en' ? ['/m/' . $locale . '/' . $slug . '.md', $locale] : ['/m/' . $slug . '.md', 'en'];
        $rows = [];
        foreach ([['README', true, 'member'], ['guide', $locale === 'fr', 'member'], ['admin', false, 'admin'], ['secret', false, 'member']] as [$slug, $translated, $audience]) {
            [$path, $served] = $file($slug, $translated);
            $rows[]          = new ManualChapter($slug, 'using', $audience === 'admin', 'tabler:book', $slug, $path, [], $served, audienceLevels: [[$audience]]);
        }

        return $rows;
    }

    /**
     * @param list<string> $refused
     */
    private function access(array $refused): ManualAccessInterface
    {
        $access = $this->createStub(ManualAccessInterface::class);
        $access->method('canReadChapter')->willReturnCallback(static fn (ManualChapter $chapter): bool => !in_array($chapter->slug, [...$refused, 'secret'], true) || $refused === []);

        return $access;
    }

    private function member(): ManualReader
    {
        return new ManualReader(ManualRoot::DEFAULT, [ManualAudiences::MEMBER]);
    }

    /**
     * @param list<ManualSearchChapter> $found
     *
     * @return list<array{0: string, 1: string, 2: int, 3: bool}>
     */
    private function rows(array $found): array
    {
        return array_map(static fn (ManualSearchChapter $entry): array => [$entry->chapter->slug, $entry->locale(), $entry->rank, $entry->fallback], $found);
    }
}
