<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Integration;

use LogicException;
use Nowo\ManualKitBundle\Audience\ManualAudiences;
use Nowo\ManualKitBundle\Audience\ManualReader;
use Nowo\ManualKitBundle\Catalog\ManualCatalog;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Render\ManualRenderer;
use Nowo\ManualKitBundle\Render\ReaderRendering;
use Nowo\ManualKitBundle\Routing\ManualLinkContext;
use Nowo\ManualKitBundle\Tests\Support\HostManualRenderer;
use Nowo\ManualKitBundle\Tests\Support\RecordingCache;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Contracts\Cache\CacheInterface;

use function dirname;
use function filemtime;
use function filesize;
use function hash;
use function implode;
use function is_file;

/**
 * 1.20 (MK-CACHE-LINK-CONTEXT): one rendering and one cache entry per link context, the links under its prefix; no
 * context is the 1.19 key and output; a tenant prefix never reads another tenant's entry.
 */
final class LinkContextRendererTest extends TestCase
{
    private const string DIRECTORY = __DIR__ . '/../Fixtures/manual';
    private const string ORG_A     = '0190c2a4-1b2c-7d3e-8f40-a1b2c3d4e5f6';
    private const string ORG_B     = '0190c2a4-1b2c-7d3e-8f40-ffffffffffff';

    public function testTheSameChapterUnderTwoContextsHasItsOwnLinksAndCacheEntry(): void
    {
        $cache    = new RecordingCache();
        $renderer = $this->renderer($cache);
        $chapter  = $this->chapter();
        $admin    = ManualReader::legacy(true);

        $plain     = $renderer->renderFor($chapter, $admin);
        $customers = $renderer->renderInContext($chapter, $admin, new ManualLinkContext('/customers'));
        $developer = $renderer->renderInContext($chapter, $admin, new ManualLinkContext('/developer'));

        self::assertStringContainsString('href="/manual/02-admin#users"', $plain->html);
        self::assertStringContainsString('href="/manual"', $plain->html);
        self::assertStringContainsString('src="/manual/images/shot.png"', $plain->html);
        self::assertStringContainsString('href="/customers/manual/02-admin#users"', $customers->html);
        self::assertStringContainsString('href="/customers/manual"', $customers->html);
        self::assertStringContainsString('src="/customers/manual/images/shot.png"', $customers->html);
        self::assertStringNotContainsString('"/manual', $customers->html);
        self::assertStringContainsString('href="/developer/manual/02-admin#users"', $developer->html);
        self::assertStringNotContainsString('/customers/', $developer->html);
        self::assertSame($plain->toc, $customers->toc);

        self::assertCount(3, $cache->keys);
        self::assertCount(3, array_unique($cache->keys), 'one cache entry per context');

        // Served from the cache afterwards, each context its own entry.
        self::assertSame($customers->html, $renderer->renderInContext($chapter, $admin, new ManualLinkContext('/customers'))->html);
        self::assertSame($plain->html, $renderer->renderFor($chapter, $admin)->html);
        self::assertSame(3, $cache->computed);
    }

    public function testAContextEntryLivesAnHourAndTheOthersADay(): void
    {
        $cache    = new RecordingCache();
        $renderer = $this->renderer($cache);
        $chapter  = $this->chapter();
        $reader   = ManualReader::legacy(false);

        $renderer->renderFor($chapter, $reader);
        $renderer->renderInContext($chapter, $reader, new ManualLinkContext('/organizations/' . self::ORG_A));

        // ZVZ-1: a prefix may hold a tenant segment from the URL, so its entries do not stay a day.
        self::assertSame([86400, 3600], array_values($cache->ttls));
    }

    public function testNoContextKeepsThe119KeyAndOutput(): void
    {
        $cache    = new RecordingCache();
        $renderer = $this->renderer($cache);
        $chapter  = $this->chapter();
        $reader   = ManualReader::legacy(false);

        $renderer->render($chapter, false);
        $renderer->renderFor($chapter, $reader);
        $renderer->renderInContext($chapter, $reader, null);

        self::assertSame([$this->legacyKey($chapter, $reader)], array_values(array_unique($cache->keys)), 'the 1.19 key, whichever entry point');
        self::assertSame(1, $cache->computed);
    }

    public function testATenantPrefixNeverReadsAnotherTenantsEntry(): void
    {
        $cache    = new RecordingCache();
        $renderer = $this->renderer($cache);
        $chapter  = $this->chapter();
        $reader   = ManualReader::legacy(false);

        $a = $renderer->renderInContext($chapter, $reader, new ManualLinkContext('/organizations/' . self::ORG_A));
        $b = $renderer->renderInContext($chapter, $reader, new ManualLinkContext('/organizations/' . self::ORG_B));

        self::assertStringContainsString('/organizations/' . self::ORG_A . '/manual', $a->html);
        self::assertStringNotContainsString(self::ORG_B, $a->html);
        self::assertStringContainsString('/organizations/' . self::ORG_B . '/manual', $b->html);
        self::assertStringNotContainsString(self::ORG_A, $b->html, 'tenant B got tenant A\'s rendering');
        self::assertNotSame($cache->keys[0], $cache->keys[1]);
        self::assertSame(2, $cache->computed);
    }

    public function testAContextNeedsALinkContextAwareRenderer(): void
    {
        $chapter = $this->chapter();
        $reader  = ManualReader::legacy(false);

        // Without a context a 1.12 renderer still renders the default root (1.19 behaviour).
        self::assertStringContainsString('host-rendered', ReaderRendering::render(new HostManualRenderer(), $chapter, $reader)->html);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('does not implement Nowo\ManualKitBundle\Render\LinkContextAwareManualRendererInterface: it cannot render the chapters under the link context "/customers"');
        ReaderRendering::render(new HostManualRenderer(), $chapter, $reader, new ManualLinkContext('/customers'));
    }

    public function testReaderRenderingPassesTheContextToTheBundleRenderer(): void
    {
        $rendered = ReaderRendering::render($this->renderer(new RecordingCache()), $this->chapter(), ManualReader::legacy(true), new ManualLinkContext('/account'));

        self::assertStringContainsString('href="/account/manual/02-admin#users"', $rendered->html);
    }

    private function renderer(CacheInterface $cache): ManualRenderer
    {
        $routes = new RouteCollection();
        $routes->add('nowo_manual_index', new Route('/manual'));
        $routes->add('nowo_manual_chapter', new Route('/manual/{chapter}'));
        $routes->add('nowo_manual_child', new Route('/manual/{parent}/{chapter}'));
        $routes->add('nowo_manual_grandchild', new Route('/manual/{grandparent}/{parent}/{chapter}'));
        $routes->add('nowo_manual_image', new Route('/manual/images/{file}'));
        $routes->add('nowo_manual_image_locale', new Route('/manual/images/{locale}/{file}'));

        return new ManualRenderer(new ManualCatalog(self::DIRECTORY), new UrlGenerator($routes, new RequestContext()), $cache, 'https://docs.example/');
    }

    private function chapter(): ManualChapter
    {
        return new ManualCatalog(self::DIRECTORY)->find('01-using') ?? self::fail('fixture');
    }

    /**
     * The key exactly as ManualRenderer 1.19 built it (device views off, no localized images, empty base URL).
     */
    private function legacyKey(ManualChapter $chapter, ManualReader $reader): string
    {
        $manifest = dirname($chapter->path) . '/manifest.yaml';

        return 'nowo_manual.' . hash('xxh128', implode('|', [
            '3',
            $chapter->slug,
            $chapter->locale,
            $chapter->translation->value,
            $reader->key(),
            new ManualAudiences()->fingerprint(),
            (string) filemtime($chapter->path),
            (string) filesize($chapter->path),
            is_file($manifest) ? (string) filemtime($manifest) : 'no-manifest',
            '',
            'no-locale-images',
            'no-devices',
        ]));
    }
}
