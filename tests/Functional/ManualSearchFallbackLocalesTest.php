<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Functional;

use Nowo\ManualKitBundle\Search\ManualSearch;
use Nowo\ManualKitBundle\Search\ManualSearchChapters;
use Nowo\ManualKitBundle\Search\ManualSearchHit;
use Nowo\ManualKitBundle\Search\ManualSearchProvider;
use Nowo\ManualKitBundle\Search\ManualSearchResult;
use Nowo\ManualKitBundle\Tests\Support\HostManualCatalog;
use Nowo\ManualKitBundle\Tests\Support\TestKernel;
use Nowo\SearchKitBundle\Model\SearchItem;
use Nowo\SearchKitBundle\Model\SearchQuery;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\Translation\LocaleAwareInterface;

use function array_map;

/**
 * 1.18 (host spec 314 FR-010): `search.fallback_locales` — the request locale first, then the fallback locales, one hit
 * per chapter and section, each with the language of its text, behind the same access rules in every locale. The
 * fixture manual: README and 01-using are translated to Spanish (01-using without its "Keyboard" section), 02-admin
 * (administrators) is not.
 */
final class ManualSearchFallbackLocalesTest extends KernelTestCase
{
    /**
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel($options['manual'] ?? [], false, null, null, $options['catalog'] ?? null);
    }

    public function testWithoutFallbackLocalesASpanishReaderOnlySearchesSpanish(): void
    {
        $search = $this->search([], ['ROLE_USER'], 'es');

        self::assertNull($search->search('keyboard', 10), 'the English-only section is not searched (1.17 behaviour)');
        $hit = ($search->search('manual', 10)->hits ?? [])[0] ?? self::fail('the home page');
        self::assertSame(['Manual', 'es', false], [$hit->title, $hit->locale, $hit->fallback]);
    }

    public function testFallbackHitsFollowTheRequestLocaleOnesAndCarryTheirLocale(): void
    {
        $search = $this->search(['search' => ['fallback_locales' => ['en']]], ['ROLE_USER'], 'es');

        self::assertSame([['Keyboard', '/en/manual/01-using#keyboard', 'Using the app', 'en', true]], $this->rows($search->search('keyboard', 10)));
        self::assertSame([['Manual', '/en/manual', 'es', false]], array_map(static fn (array $row): array => [$row[0], $row[1], $row[3], $row[4]], $this->rows($search->search('manual', 10))), 'one hit per chapter: the Spanish one');
        self::assertSame(1, $search->search('manual', 10)?->total);

        // Spanish "Filtrar la lista" first, then the English section (another anchor), then the English chapter title.
        $result = $search->search('list', 10) ?? self::fail('a match in both locales');
        self::assertSame([['Filtrar la lista', 'es', false], ['Filter the list', 'en', true]], array_map(static fn (ManualSearchHit $hit): array => [$hit->title, $hit->locale, $hit->fallback], $result->hits));
        self::assertSame([['Using the app', 'en', true]], array_map(static fn (ManualSearchHit $hit): array => [$hit->title, $hit->locale, $hit->fallback], $search->search('using', 10)->hits ?? []));
        self::assertCount(1, $search->search('list', 1)->hits ?? [], 'the limit applies after the merge');
        self::assertSame(2, $search->search('list', 1)?->total);
    }

    public function testTheAccessRulesAreTheSameInEveryLocale(): void
    {
        self::assertNull($this->search(['search' => ['fallback_locales' => ['en']]], ['ROLE_USER'], 'es')->search('users', 10), 'the admin chapter, in no locale');

        $hits = $this->search(['search' => ['fallback_locales' => ['en']]], ['ROLE_ADMIN', 'ROLE_USER'], 'es')->search('users', 10)->hits ?? [];
        self::assertSame([['Users', 'en', true]], array_map(static fn (ManualSearchHit $hit): array => [$hit->title, $hit->locale, $hit->fallback], $hits), 'untranslated: its English text once, marked');
        self::assertNull($this->search(['search' => ['fallback_locales' => ['en']]], [], 'es')->search('manual', 10), 'no reader');
    }

    public function testTheHeaderGroupMarksFallbackRowsWithALocaleBadge(): void
    {
        $this->search(['search' => ['fallback_locales' => ['en']]], ['ROLE_USER'], 'es');
        $provider = self::getContainer()->get(ManualSearchProvider::class);
        self::assertInstanceOf(ManualSearchProvider::class, $provider);

        $group = $provider->search(new SearchQuery('list', new InMemoryUser('alice', null, ['ROLE_USER']), 10)) ?? self::fail('a match');
        self::assertSame([['Filtrar la lista', null], ['Filter the list', ['label' => 'EN', 'tone' => 'neutral']]], array_map(static fn (SearchItem $item): array => [$item->title, $item->badge?->toArray()], $group->items));
    }

    public function testAHostCatalogWithoutAllInGivesTheSameHits(): void
    {
        $search = $this->search(['search' => ['fallback_locales' => ['en']]], ['ROLE_USER'], 'es', HostManualCatalog::class);

        self::assertSame([['Keyboard', '/en/manual/01-using#keyboard', 'Using the app', 'en', true]], $this->rows($search->search('keyboard', 10)));
        self::assertInstanceOf(ManualSearchChapters::class, self::getContainer()->get(ManualSearchChapters::class));
    }

    /**
     * FrankenPHP worker mode, kernel reset off: one instance serves alternating locales with the same answers.
     */
    public function testOneInstanceServesAlternatingLocalesInAKeptAliveKernel(): void
    {
        $search  = $this->search(['search' => ['fallback_locales' => ['en']]], ['ROLE_USER'], 'es');
        $answers = [];
        for ($round = 0; $round < 2; ++$round) {
            foreach (['es', 'en', 'es'] as $locale) {
                $this->switchReader(['ROLE_USER'], $locale);
                $answers[$round][] = $this->rows($search->search('list', 10));
            }
        }

        self::assertSame([['Filter the list', '/en/manual/01-using#filters', 'Using the app', 'en', false]], $answers[0][1], 'an English reader: no fallback, nothing marked');
        self::assertSame($answers[0][0], $answers[0][2]);
        self::assertSame($answers[0], $answers[1]);
    }

    /**
     * Boots a kernel with the given configuration for one reader.
     *
     * @param array<string, mixed> $config
     * @param list<string> $roles
     * @param class-string|null $catalog
     */
    private function search(array $config, array $roles, string $locale, ?string $catalog = null): ManualSearch
    {
        self::ensureKernelShutdown();
        self::bootKernel(['manual' => $config, 'catalog' => $catalog]);
        $urls = self::getContainer()->get(UrlGeneratorInterface::class);
        self::assertInstanceOf(UrlGeneratorInterface::class, $urls);
        $urls->getContext()->setParameter('_locale', 'en');
        $this->switchReader($roles, $locale);
        $search = self::getContainer()->get('test.manual_search');
        self::assertInstanceOf(ManualSearch::class, $search);

        return $search;
    }

    /**
     * @param list<string> $roles
     */
    private function switchReader(array $roles, string $locale): void
    {
        $container = self::getContainer();
        $requests  = $container->get(RequestStack::class);
        self::assertInstanceOf(RequestStack::class, $requests);
        while ($requests->pop() instanceof Request) {
        }
        $request = Request::create('/');
        $request->setLocale($locale);
        $requests->push($request);
        $translator = $container->get('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale($locale);
        $tokens = $container->get(TokenStorageInterface::class);
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken($roles === [] ? null : new UsernamePasswordToken(new InMemoryUser('u', null, $roles), 'main', $roles));
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string|null, 4: bool}>
     */
    private function rows(?ManualSearchResult $result): array
    {
        return array_map(static fn (ManualSearchHit $hit): array => [$hit->title, $hit->url, $hit->subtitle, $hit->locale, $hit->fallback], $result->hits ?? []);
    }
}
