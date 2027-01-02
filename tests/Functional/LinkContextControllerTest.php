<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Functional;

use Nowo\ManualKitBundle\Tests\Support\HostManualRenderer;
use Nowo\ManualKitBundle\Tests\Support\TestKernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * 1.20 (MK-CACHE-LINK-CONTEXT): the manual imported a second and third time under section prefixes with a
 * `_manual_link_context` default. Each section's pages link, redirect and show images under their own prefix, the
 * original import keeps the 1.19 links, and no section (or organization) gets another one's rendering.
 */
final class LinkContextControllerTest extends WebTestCase
{
    private const string ORG_A = '0190c2a4-1b2c-7d3e-8f40-a1b2c3d4e5f6';
    private const string ORG_B = '0190c2a4-1b2c-7d3e-8f40-ffffffffffff';

    /**
     * @param array<string, mixed> $options `renderer`: true for a 1.12-style host renderer
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel([], false, null, null, null, ($options['renderer'] ?? false) === true ? HostManualRenderer::class : null, null, true);
    }

    public function testASectionPageLinksUnderItsPrefixAndTheOriginalOneDoesNot(): void
    {
        $client = $this->signedIn('admin');

        $customers = $client->request('GET', '/customers/en/manual/01-using');
        self::assertResponseIsSuccessful();
        self::assertSame('/customers/en/manual', $customers->filter('[data-testid="manual-chapter"] a:contains("the README")')->attr('href'));
        foreach ($this->hrefs($customers, '[data-testid="manual-chapter"] a[href^="/"], [data-testid="manual-nav"] a') as $href) {
            self::assertStringStartsWith('/customers/en/manual', $href);
        }
        self::assertSame('/customers/en/manual/02-admin#users', $customers->filter('[data-testid="manual-chapter"] a[href*="02-admin"]')->attr('href'));
        self::assertSame('/customers/en/manual/images/shot.png', $customers->filter('[data-testid="manual-chapter"] img')->first()->attr('src'));
        self::assertSame('/customers/en/manual', $customers->filter('[data-testid="manual-previous"]')->attr('href'));
        self::assertSame(['/customers/en/manual', '/customers/en/manual/01-using', '/customers/en/manual/02-admin'], $this->hrefs($customers, '[data-testid^="manual-nav-"]'));

        // The same chapter at its original address right after: 1.19 links, never the section's.
        $plain = $client->request('GET', '/en/manual/01-using');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('/customers/', (string) $client->getResponse()->getContent());
        self::assertSame('/en/manual/02-admin#users', $plain->filter('[data-testid="manual-chapter"] a[href*="02-admin"]')->attr('href'));
        self::assertSame(['/en/manual', '/en/manual/01-using', '/en/manual/02-admin'], $this->hrefs($plain, '[data-testid^="manual-nav-"]'));

        // And the section again, from its own cache entry.
        $client->request('GET', '/customers/en/manual/01-using');
        self::assertStringContainsString('href="/customers/en/manual/02-admin#users"', (string) $client->getResponse()->getContent());

        $index = $client->request('GET', '/customers/en/manual');
        self::assertResponseIsSuccessful();
        self::assertSame('/customers/en/manual/01-using#filters', $index->filter('[data-testid="manual-chapter"] a[href*="01-using"]')->attr('href'));
    }

    public function testImagesAndRedirectsFollowTheSection(): void
    {
        $client = $this->signedIn('alice');

        $client->request('GET', '/customers/en/manual/images/shot.png');
        self::assertResponseIsSuccessful('an image of a member chapter, checked against the section\'s rendering');
        $client->request('GET', '/customers/en/manual/images/phone.png');
        self::assertResponseStatusCodeSame(404, 'an admin chapter\'s image stays hidden under a prefix too');

        $client->request('GET', '/customers/en/manual/01-using.md');
        self::assertResponseRedirects('/customers/en/manual/01-using', 301);
        $client->request('GET', '/en/manual/01-using.md');
        self::assertResponseRedirects('/en/manual/01-using', 301);
    }

    public function testAnOrganizationNeverGetsAnotherOrganizationsRendering(): void
    {
        $client = $this->signedIn('alice');

        $client->request('GET', '/organizations/' . self::ORG_A . '/en/manual/01-using');
        self::assertResponseIsSuccessful();
        $a = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('href="/organizations/' . self::ORG_A . '/en/manual"', $a);
        self::assertStringContainsString('src="/organizations/' . self::ORG_A . '/en/manual/images/shot.png"', $a);

        $client->request('GET', '/organizations/' . self::ORG_B . '/en/manual/01-using');
        self::assertResponseIsSuccessful();
        $b = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('href="/organizations/' . self::ORG_B . '/en/manual"', $b);
        self::assertStringNotContainsString(self::ORG_A, $b, 'organization B was served organization A\'s links');

        $client->request('GET', '/organizations/' . self::ORG_B . '/en/manual/images/shot.png');
        self::assertResponseIsSuccessful();
    }

    public function testAPlaceholderValueThatMakesNoSafePrefixIsA404(): void
    {
        $client = $this->signedIn('alice');

        $client->request('GET', '/loose/acme/en/manual/01-using');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('href="/loose/acme/en/manual"', (string) $client->getResponse()->getContent());

        foreach (['/loose/@x/en/manual/01-using', '/loose/a%20b/en/manual', '/loose/..x/en/manual/images/shot.png', '/loose/@x/en/manual/01-using.md'] as $path) {
            $client->request('GET', $path);
            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    public function testA112RendererIsRefusedOnAPageWithAContext(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient(['renderer' => true], ['PHP_AUTH_USER' => 'alice', 'PHP_AUTH_PW' => 'x']);

        $client->request('GET', '/en/manual/01-using');
        self::assertResponseIsSuccessful('without a context the old renderer still serves the default root');
        self::assertStringContainsString('host-rendered 01-using', (string) $client->getResponse()->getContent());

        $client->request('GET', '/customers/en/manual/01-using');
        self::assertResponseStatusCodeSame(500, 'never served without its section\'s links');
    }

    /**
     * @return list<string>
     */
    private function hrefs(Crawler $crawler, string $selector): array
    {
        return $crawler->filter($selector)->each(static fn (Crawler $a): string => (string) $a->attr('href'));
    }

    private function signedIn(string $user): KernelBrowser
    {
        return self::createClient([], ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'x']);
    }
}
