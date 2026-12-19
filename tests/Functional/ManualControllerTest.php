<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Functional;

use Nowo\ManualKitBundle\Tests\Support\TestKernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelInterface;

final class ManualControllerTest extends WebTestCase
{
    /**
     * @param array{manual?: array<string, mixed>} $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel($options['manual'] ?? []);
    }

    public function testAnonymousVisitorsAreAskedToSignIn(): void
    {
        $client = self::createClient();
        $client->request('GET', '/en/manual');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAMemberReadsTheHomeAndTheChaptersButNotTheAdminOnes(): void
    {
        $client = $this->signedIn('alice');

        $crawler = $client->request('GET', '/en/manual');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Manual');
        self::assertSelectorTextSame('title', 'Manual');
        self::assertSame(['README', '01-using'], $crawler->filter('[data-testid^="manual-nav-"]')->each(static fn ($a): string => substr((string) $a->attr('data-testid'), 11)));
        self::assertSame('page', $crawler->filter('[data-testid="manual-nav-README"]')->attr('aria-current'));
        self::assertSame('/bundles/nowomanualkit/css/manual.css', $crawler->filter('link[rel="stylesheet"]')->attr('href'));
        self::assertSelectorNotExists('script[src="/bundles/nowomanualkit/js/manual-lightbox.js"]');
        self::assertSelectorNotExists('[data-testid="manual-translation-notice"]');
        self::assertSelectorNotExists('[data-testid="manual-previous"]');
        self::assertSame('/en/manual/01-using', $crawler->filter('[data-testid="manual-next"]')->attr('href'));

        $crawler = $client->request('GET', '/en/manual/01-using');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('title', 'Using the app');
        self::assertSame('/en/manual', $crawler->filter('[data-testid="manual-previous"]')->attr('href'));
        self::assertSelectorNotExists('[data-testid="manual-next"]');
        self::assertSelectorExists('[data-testid="manual-toc"] a[href="#filters"]');
        self::assertSelectorExists('[data-testid="manual-lightbox"]');

        $client->request('GET', '/en/manual/02-admin');
        self::assertResponseStatusCodeSame(404, 'no existence oracle');
        $client->request('GET', '/en/manual/README');
        self::assertResponseStatusCodeSame(404, 'the home lives at the index');
        $client->request('GET', '/en/manual/99-nope');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAdministratorReadsTheAdminChapters(): void
    {
        $client  = $this->signedIn('admin');
        $crawler = $client->request('GET', '/en/manual/01-using');

        self::assertSame('/en/manual/02-admin', $crawler->filter('[data-testid="manual-next"]')->attr('href'));
        $client->request('GET', '/en/manual/02-admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Administration');
    }

    public function testTheSpanishManualShowsTranslationsAndSaysWhenOneIsMissingOrOutdated(): void
    {
        $client = $this->signedIn('admin');

        $crawler = $client->request('GET', '/es/manual');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-testid="manual-translation-notice"]');
        self::assertSame('Inicio del manual', trim($crawler->filter('[data-testid="manual-nav-README"]')->text()));
        self::assertSelectorTextContains('.manual-prose', 'Empieza por');

        $client->request('GET', '/es/manual/01-using');
        self::assertSelectorTextSame('h1', 'Usar la aplicación');
        self::assertSelectorExists('.nowo-manual__notice--outdated');

        $client->request('GET', '/es/manual/02-admin');
        self::assertSelectorTextSame('h1', 'Administration');
        self::assertSelectorTextContains('.nowo-manual__notice--missing', 'aún no está traducido');
    }

    public function testMarkdownLinksRedirectToTheChapter(): void
    {
        $client = $this->signedIn('alice');

        $client->request('GET', '/en/manual/01-using.md');
        self::assertResponseRedirects('/en/manual/01-using', 301);
        $client->request('GET', '/en/manual/README.md');
        self::assertResponseRedirects('/en/manual', 301);
        $client->request('GET', '/en/manual/99-nope.md');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/en/manual/02-admin.md');
        self::assertResponseStatusCodeSame(404, 'no existence oracle for admin chapters');
    }

    public function testImagesAreServedSandboxed(): void
    {
        $client = $this->signedIn('alice');

        $client->request('GET', '/en/manual/images/logo.svg');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        $client->request('GET', '/en/manual/images/missing.png');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/en/manual/images/shot.png');
        self::assertResponseIsSuccessful('shown in a member chapter');
        $client->request('GET', '/en/manual/images/phone.png');
        self::assertResponseStatusCodeSame(404, 'only the admin chapter shows it');

        $client->setServerParameter('PHP_AUTH_USER', 'admin');
        $client->request('GET', '/en/manual/images/phone.png');
        self::assertResponseIsSuccessful();
    }

    public function testAnImageSymlinkedOutOfTheImagesDirectoryIsNotServed(): void
    {
        $directory = sys_get_temp_dir() . '/manual-image-link-' . bin2hex(random_bytes(4));
        $outside   = sys_get_temp_dir() . '/manual-image-outside-' . bin2hex(random_bytes(4)) . '.png';
        mkdir($directory . '/images', 0o777, true);
        file_put_contents($directory . '/README.md', "# Home\n");
        file_put_contents($directory . '/images/inside.png', 'inside');
        file_put_contents($outside, 'outside');
        symlink($outside, $directory . '/images/out.png');
        symlink($directory . '/images/inside.png', $directory . '/images/alias.png');
        try {
            $client = self::createClient(['manual' => ['directory' => $directory]], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'x']);
            $client->request('GET', '/en/manual/images/out.png');
            self::assertResponseStatusCodeSame(404, 'a symbolic link out of the images directory');
            $client->request('GET', '/en/manual/images/alias.png');
            self::assertResponseIsSuccessful('a link to a file inside the directory');
        } finally {
            @unlink($outside);
            @unlink($directory . '/images/out.png');
            @unlink($directory . '/images/alias.png');
            @unlink($directory . '/images/inside.png');
            @unlink($directory . '/README.md');
            @rmdir($directory . '/images');
            @rmdir($directory);
        }
    }

    public function testALocalizedImageIsServedOnlyWhenAChapterOfThatLocaleShowsIt(): void
    {
        $directory = $this->localizedManual();
        $outside   = sys_get_temp_dir() . '/manual-locale-outside-' . bin2hex(random_bytes(4));
        mkdir($outside);
        file_put_contents($outside . '/secret.webp', 'secret');
        symlink($outside . '/secret.webp', $directory . '/images/es/out.webp');
        symlink($directory . '/images/a.webp', $directory . '/images/es/alias.webp');
        // 1.18 (ZMX-I2): a link inside the locale folder is served; one to elsewhere in images/ is not (nor rendered).
        symlink($directory . '/images/es/a.webp', $directory . '/images/es/inner.webp');
        symlink($directory . '/images/b.webp', $directory . '/images/es/b.webp');
        try {
            $client = self::createClient(['manual' => ['directory' => $directory]], ['PHP_AUTH_USER' => 'alice', 'PHP_AUTH_PW' => 'x']);

            $client->request('GET', '/en/manual/images/es/a.webp');
            self::assertResponseIsSuccessful('a member: the Spanish chapter shows it');
            self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
            $client->request('GET', '/en/manual/images/a.webp');
            self::assertResponseIsSuccessful('the English image keeps its flat route');
            $client->request('GET', '/en/manual/images/es/b.webp');
            self::assertResponseStatusCodeSame(404, 'no localized copy of b.webp');
            $client->request('GET', '/en/manual/images/fr/a.webp');
            self::assertResponseStatusCodeSame(404, 'a locale that is not configured');
            $client->request('GET', '/en/manual/images/en/a.webp');
            self::assertResponseStatusCodeSame(404, 'the source locale has no folder');
            $client->request('GET', '/en/manual/images/es/orphan.webp');
            self::assertResponseStatusCodeSame(404, 'no chapter of that locale shows it');
            $client->request('GET', '/en/manual/images/es/admin.webp');
            self::assertResponseStatusCodeSame(404, 'only the admin chapter shows it');
            $client->request('GET', '/en/manual/images/es/out.webp');
            self::assertResponseStatusCodeSame(404);

            foreach (['/en/manual/images/es/..%2Fa.webp', '/en/manual/images/%2e%2e/a.webp', '/en/manual/images/es/%2e%2e%2fa.webp', '/en/manual/images/es/..%5Ca.webp', '/en/manual/images/es%5C..%5Ca.webp', '/en/manual/images/..%5Ces/a.webp', '/en/manual/images/es//etc/passwd.webp', '/en/manual/images/es/' . rawurlencode($directory . '/images/a.webp'), '/en/manual/images/es/.hidden.webp'] as $path) {
                $client->request('GET', $path);
                self::assertTrue($client->getResponse()->getStatusCode() >= 400, $path . ' is refused');
                self::assertNotSame(200, $client->getResponse()->getStatusCode(), $path);
            }

            $client->setServerParameter('PHP_AUTH_USER', 'admin');
            $client->request('GET', '/en/manual/images/es/admin.webp');
            self::assertResponseIsSuccessful('an administrator reads every chapter');
            $client->request('GET', '/en/manual/images/es/out.webp');
            self::assertResponseStatusCodeSame(404, 'a symbolic link out of images/');
            $client->request('GET', '/en/manual/images/es/alias.webp');
            self::assertResponseStatusCodeSame(404, '1.18 (ZMX-I2): a link out of images/es/, even to images/');
            $client->request('GET', '/en/manual/images/es/inner.webp');
            self::assertResponseIsSuccessful('a link to a file inside images/es/');
            $client->request('GET', '/es/manual/01-a');
            self::assertResponseIsSuccessful();
            $html = (string) $client->getResponse()->getContent();
            self::assertStringContainsString('/images/es/a.webp"', $html);
            self::assertStringContainsString('/images/b.webp"', $html, 'the linked-out copy falls back to the shared image');
            self::assertStringNotContainsString('/images/es/b.webp', $html);
            $client->request('GET', '/en/manual/images/fr/a.webp');
            self::assertResponseStatusCodeSame(404, 'not even an administrator reads an unconfigured locale');
        } finally {
            new Filesystem()->remove([$directory, $outside]);
        }
    }

    public function testALocaleFolderSymlinkedOutOfTheImagesDirectoryIsNotServed(): void
    {
        $directory = sys_get_temp_dir() . '/manual-locale-folder-' . bin2hex(random_bytes(4));
        $outside   = sys_get_temp_dir() . '/manual-locale-folder-outside-' . bin2hex(random_bytes(4));
        mkdir($directory . '/images', 0o777, true);
        mkdir($directory . '/es');
        mkdir($outside);
        file_put_contents($directory . '/manifest.yaml', "chapters:\n  - { slug: README }\n");
        file_put_contents($directory . '/README.md', "# Home\n\n![A](images/a.webp)\n");
        file_put_contents($directory . '/es/README.md', "# Inicio\n\n![A](../images/a.webp)\n");
        file_put_contents($directory . '/images/a.webp', 'english');
        file_put_contents($outside . '/a.webp', 'outside');
        symlink($outside, $directory . '/images/es');
        try {
            $client = self::createClient(['manual' => ['directory' => $directory]], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'x']);
            $client->request('GET', '/en/manual/images/es/a.webp');
            self::assertResponseStatusCodeSame(404);
            $crawler = $client->request('GET', '/es/manual');
            self::assertResponseIsSuccessful();
            self::assertSame('/es/manual/images/a.webp', $crawler->filter('img')->attr('src'), 'the page keeps the English image');
        } finally {
            new Filesystem()->remove([$directory, $outside]);
        }
    }

    public function testAnAdminOnlyHomeIsHiddenFromMembers(): void
    {
        $directory = sys_get_temp_dir() . '/manual-admin-home-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/manifest.yaml', "chapters:\n  - { slug: README, audience: admin }\n");
        file_put_contents($directory . '/README.md', "# Home\n");
        try {
            $client = self::createClient(['manual' => ['directory' => $directory]], ['PHP_AUTH_USER' => 'alice', 'PHP_AUTH_PW' => 'x']);
            $client->request('GET', '/en/manual');
            self::assertResponseStatusCodeSame(404);
        } finally {
            new Filesystem()->remove($directory);
        }
    }

    public function testAPublicManualAndACustomTemplate(): void
    {
        $client = self::createClient(['manual' => ['role' => '', 'template' => '@NowoManualKitBundle/layout.html.twig']]);

        $client->request('GET', '/en/manual');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-testid="manual"]', 'the configured template renders');
    }

    public function testTheStandaloneLightboxScriptComesFromTheAssetPackageWhenEnabled(): void
    {
        $client = self::createClient(['manual' => ['standalone_lightbox' => true]], ['PHP_AUTH_USER' => 'alice', 'PHP_AUTH_PW' => 'x']);
        $client->request('GET', '/en/manual');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'script[src="/bundles/nowomanualkit/js/manual-lightbox.js"][defer]');
    }

    /**
     * A manual with a Spanish translation of one chapter, localized (and English) screenshots and an admin chapter.
     */
    private function localizedManual(): string
    {
        $directory = sys_get_temp_dir() . '/manual-locale-serve-' . bin2hex(random_bytes(4));
        mkdir($directory . '/images/es', 0o777, true);
        mkdir($directory . '/images/fr');
        mkdir($directory . '/images/en');
        mkdir($directory . '/es');
        file_put_contents($directory . '/manifest.yaml', "chapters:\n  - { slug: README }\n  - { slug: 01-a }\n  - { slug: 02-admin, audience: admin }\n");
        file_put_contents($directory . '/README.md', "# Home\n");
        file_put_contents($directory . '/01-a.md', "# A\n\n![A](images/a.webp) ![B](images/b.webp)\n");
        file_put_contents($directory . '/es/01-a.md', "# A\n\n![A](../images/a.webp) ![B](../images/b.webp)\n");
        file_put_contents($directory . '/02-admin.md', "# Admin\n\n![Admin](images/admin.webp)\n");
        file_put_contents($directory . '/es/02-admin.md', "# Admin\n\n![Admin](../images/admin.webp)\n");
        foreach (['a.webp', 'b.webp', 'admin.webp', 'es/a.webp', 'es/admin.webp', 'es/orphan.webp', 'fr/a.webp', 'en/a.webp'] as $file) {
            file_put_contents($directory . '/images/' . $file, 'x');
        }

        return $directory;
    }

    private function signedIn(string $user): KernelBrowser
    {
        return self::createClient([], ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'x']);
    }
}
