<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\Catalog;

use Nowo\ManualKitBundle\Catalog\ManualCatalog;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Model\TranslationState;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Service\ResetInterface;

use function array_keys;
use function array_map;
use function bin2hex;
use function class_implements;
use function file_put_contents;
use function filemtime;
use function hrtime;
use function min;
use function mkdir;
use function random_bytes;
use function sleep;
use function sprintf;
use function str_repeat;
use function sys_get_temp_dir;
use function time;
use function touch;
use function unlink;

use const INF;

/**
 * 1.19 (MK-SCAN-MEMO): the catalog reads the manifest once per instance and reads it again as soon as a file the
 * read depended on changes — the worker case (one instance, never reset) must never serve an old manifest.
 */
final class ManualCatalogMemoTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/manual-memo-' . bin2hex(random_bytes(4)) . '/manual';
        mkdir($this->directory . '/es', recursive: true);
        file_put_contents($this->directory . '/manifest.yaml', "chapters:\n  - { slug: README }\n  - { slug: 01-a }\n");
        file_put_contents($this->directory . '/README.md', "# Home\n");
        file_put_contents($this->directory . '/01-a.md', "# First\n\n## Part\n");
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory . '/..');
    }

    public function testTheReadIsKeptWhileNoFileChanges(): void
    {
        $this->settle();
        $catalog = new ManualCatalog($this->directory, 'en', ['en', 'es']);
        $catalog->all();
        // A marker in the kept read: it is only seen when the next calls do not read the manifest again.
        $this->markKeptRead($catalog);

        self::assertSame(['marker'], $catalog->problems());
        self::assertSame('01-a', $catalog->find('01-a', 'es')?->slug);
        self::assertSame(['marker'], $catalog->problems(), 'another locale reuses the same read');
    }

    public function testResetDropsTheKeptRead(): void
    {
        $catalog = new ManualCatalog($this->directory);
        self::assertContains(ResetInterface::class, class_implements($catalog));
        $catalog->all();
        $this->markKeptRead($catalog);

        $catalog->reset();

        self::assertNull(new ReflectionProperty(ManualCatalog::class, 'tree')->getValue($catalog));
        self::assertSame([], $catalog->problems());
    }

    public function testAManifestEditedWithinTheSameSecondAndSizeIsReadAgain(): void
    {
        $catalog = new ManualCatalog($this->directory);
        file_put_contents($this->directory . '/02-b.md', "# Second\n");
        $this->settle();
        self::assertNull($catalog->find('02-b'));
        $mtime = (int) filemtime($this->directory . '/manifest.yaml');

        // Same length, same modification time: only the content hash tells it apart.
        file_put_contents($this->directory . '/manifest.yaml', "chapters:\n  - { slug: README }\n  - { slug: 02-b }\n");
        touch($this->directory . '/manifest.yaml', $mtime);

        self::assertSame('Second', $catalog->find('02-b')?->title);
        self::assertNull($catalog->find('01-a'));
    }

    public function testAChangedOrRemovedManifestIsSeen(): void
    {
        $catalog = new ManualCatalog($this->directory);
        self::assertCount(2, $catalog->all());

        unlink($this->directory . '/manifest.yaml');
        self::assertSame([], $catalog->all());
        self::assertStringContainsString('manifest.yaml not found', $catalog->problems()[0]);

        file_put_contents($this->directory . '/manifest.yaml', "chapters: [\n");
        self::assertStringContainsString('cannot be parsed', $catalog->problems()[0]);

        file_put_contents($this->directory . '/manifest.yaml', "chapters:\n  - { slug: README }\n");
        self::assertSame(['README'], $this->slugs($catalog->all()));
    }

    public function testAnEditedChapterFileGivesItsNewTitle(): void
    {
        $catalog = new ManualCatalog($this->directory);
        self::assertSame('First', $catalog->find('01-a')?->title);

        file_put_contents($this->directory . '/01-a.md', "# First, renamed\n");

        self::assertSame('First, renamed', $catalog->find('01-a')?->title);
    }

    /**
     * ZNR-L1: a copy that keeps the old modification time (`cp -p`, `rsync -t --inplace`, `tar x`) still changes the
     * change time, so a file whose ctime is this second is not trusted either.
     */
    public function testACopyKeepingAnOldModificationTimeIsSeen(): void
    {
        $this->settle();
        $old = time() - 3600;
        file_put_contents($this->directory . '/01-a.md', "# One\n");
        touch($this->directory . '/01-a.md', $old);
        $catalog = new ManualCatalog($this->directory);
        self::assertSame('One', $catalog->find('01-a')?->title);

        file_put_contents($this->directory . '/01-a.md', "# Two\n");
        touch($this->directory . '/01-a.md', $old);

        self::assertSame('Two', $catalog->find('01-a')?->title);
    }

    public function testATranslationRemovedAfterAKeptReadIsSeen(): void
    {
        $hash = ManualCatalog::sourceHash("# First\n\n## Part\n");
        file_put_contents($this->directory . '/es/01-a.md', "<!-- translation-of: {$hash} -->\n# Primero\n");
        $this->settle();
        $catalog = new ManualCatalog($this->directory, 'en', ['en', 'es']);
        self::assertSame(TranslationState::Translated, $catalog->find('01-a', 'es')?->translation);

        unlink($this->directory . '/es/01-a.md');

        $source = $catalog->find('01-a', 'es');
        self::assertSame([TranslationState::Missing, 'First'], [$source?->translation, $source?->title]);
    }

    /** A locale nobody configured (any request locale) reads the source list: no new kept entry per locale. */
    public function testAnUnconfiguredLocaleAddsNoKeptList(): void
    {
        $this->settle();
        $catalog = new ManualCatalog($this->directory, 'en', ['en', 'es']);
        $catalog->find('01-a');
        foreach (['fr', 'de', 'xx-unknown', 'en'] as $locale) {
            self::assertSame(TranslationState::Source, $catalog->find('01-a', $locale)?->translation);
        }

        self::assertSame([''], array_keys((array) new ReflectionProperty(ManualCatalog::class, 'lists')->getValue($catalog)));
        $catalog->find('01-a', 'es');
        self::assertSame(['', 'es'], array_keys((array) new ReflectionProperty(ManualCatalog::class, 'lists')->getValue($catalog)));
    }

    /** ZNR-I2: an include whose wildcard is a folder segment sees a folder added and a file added to a folder. */
    public function testAnIncludeWithAWildcardFolderSeesNewFoldersAndFiles(): void
    {
        file_put_contents($this->directory . '/manifest.yaml', "chapters:\n  - { slug: README }\n  - { include: ../docs/*/*.md }\n");
        mkdir($this->directory . '/../docs/a', recursive: true);
        file_put_contents($this->directory . '/../docs/a/one.md', "# One\n");
        $this->settle();
        $catalog = new ManualCatalog($this->directory);
        self::assertSame(['README', 'one'], $this->slugs($catalog->all()));

        mkdir($this->directory . '/../docs/b');
        file_put_contents($this->directory . '/../docs/b/two.md', "# Two\n");
        file_put_contents($this->directory . '/../docs/a/three.md', "# Three\n");

        self::assertSame(['README', 'one', 'three', 'two'], $this->slugs($catalog->all()));
    }

    /** Times are whole seconds: a file written this second is checked again until it settles. */
    public function testTwoWritesOfTheSameSizeInTheSameSecondAreBothSeen(): void
    {
        file_put_contents($this->directory . '/01-a.md', "# One\n");
        $catalog = new ManualCatalog($this->directory);
        self::assertSame('One', $catalog->find('01-a')?->title);

        file_put_contents($this->directory . '/01-a.md', "# Two\n");

        self::assertSame('Two', $catalog->find('01-a')?->title);
    }

    public function testATranslationThatAppearsOrGoesStaleIsSeen(): void
    {
        $catalog = new ManualCatalog($this->directory, 'en', ['en', 'es']);
        self::assertSame(TranslationState::Missing, $catalog->find('01-a', 'es')?->translation);

        $hash = ManualCatalog::sourceHash("# First\n\n## Part\n");
        file_put_contents($this->directory . '/es/01-a.md', "<!-- translation-of: {$hash} -->\n# Primero\n");
        $translated = $catalog->find('01-a', 'es');
        self::assertSame([TranslationState::Translated, 'Primero'], [$translated?->translation, $translated?->title]);

        file_put_contents($this->directory . '/01-a.md', "# First\n\n## Part two\n");
        self::assertSame(TranslationState::Outdated, $catalog->find('01-a', 'es')?->translation);
        self::assertSame(TranslationState::Source, $catalog->find('01-a', 'fr')?->translation, 'a locale without translations reads the source');
    }

    public function testAChapterFileThatAppearsOrAFileAddedToAnIncludeIsSeen(): void
    {
        file_put_contents($this->directory . '/manifest.yaml', "chapters:\n  - { slug: README }\n  - { slug: 03-c }\n  - { include: ../adr }\n");
        mkdir($this->directory . '/../adr');
        file_put_contents($this->directory . '/../adr/0001.md', "# One\n");
        $this->settle();
        $catalog = new ManualCatalog($this->directory);
        self::assertSame(['README', '0001'], $this->slugs($catalog->all()));

        file_put_contents($this->directory . '/03-c.md', "# Third\n");
        file_put_contents($this->directory . '/../adr/0002.md', "# Two\n");

        self::assertSame(['README', '03-c', '0001', '0002'], $this->slugs($catalog->all()));
    }

    /**
     * The measurement behind MK-SCAN-MEMO: `find()` on a kept read only checks the files (no manifest parse, no
     * chapter resolution). Measured 14× to 25× faster (see docs/USAGE.md); asserted only as faster, so a slow or busy
     * runner cannot fail it ({@see self::testTheReadIsKeptWhileNoFileChanges()} proves the read is not repeated).
     */
    public function testFindOnAKeptReadIsManyTimesFasterThanAFreshRead(): void
    {
        $locales  = ['en', 'es', 'fr', 'de', 'it', 'pt', 'ca'];
        $manifest = "chapters:\n  - { slug: README }\n";
        file_put_contents($this->directory . '/README.md', "# Home\n");
        for ($i = 1; $i < 120; ++$i) {
            $manifest .= sprintf("  - { slug: c-%d, tags: [a, b] }\n", $i);
            file_put_contents(sprintf('%s/c-%d.md', $this->directory, $i), sprintf("# Chapter %d\n\n%s\n", $i, str_repeat('Text. ', 50)));
        }
        file_put_contents($this->directory . '/manifest.yaml', $manifest);
        $this->settle();

        $fresh = $this->time(fn (): ?ManualChapter => new ManualCatalog($this->directory, 'en', $locales)->find('c-119', 'es'));
        $kept  = new ManualCatalog($this->directory, 'en', $locales);
        $kept->find('c-119', 'es');
        $memo = $this->time(static fn (): ?ManualChapter => $kept->find('c-119', 'es'));

        self::assertLessThan($fresh, $memo, sprintf('fresh read %.3f ms, kept read %.3f ms', $fresh * 1000, $memo * 1000));
    }

    /** Seconds per call, best of 20. */
    private function time(callable $call): float
    {
        $best = INF;
        for ($i = 0; $i < 20; ++$i) {
            $start = hrtime(true);
            $call();
            $best = min($best, (hrtime(true) - $start) / 1e9);
        }

        return $best;
    }

    /** Waits until every file written so far is older than the catalog's two-second racy window (ctime cannot be set). */
    private function settle(): void
    {
        sleep(2);
    }

    private function markKeptRead(ManualCatalog $catalog): void
    {
        $property = new ReflectionProperty(ManualCatalog::class, 'tree');
        $tree     = $property->getValue($catalog);
        self::assertIsArray($tree);
        $tree['problems'] = ['marker'];
        $property->setValue($catalog, $tree);
    }

    /**
     * @param list<ManualChapter> $chapters
     *
     * @return list<string>
     */
    private function slugs(array $chapters): array
    {
        return array_map(static fn (ManualChapter $chapter): string => $chapter->slug, $chapters);
    }
}
