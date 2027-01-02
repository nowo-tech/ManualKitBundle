<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\Twig;

use Closure;
use LogicException;
use Nowo\ManualKitBundle\Catalog\ManualCatalog;
use Nowo\ManualKitBundle\Routing\ManualLinkContext;
use Nowo\ManualKitBundle\Routing\RequestAttributeLinkContextResolver;
use Nowo\ManualKitBundle\Twig\ManualLinkExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\UrlPackage;
use Symfony\Component\Asset\VersionStrategy\EmptyVersionStrategy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

use function dirname;

final class ManualLinkExtensionTest extends TestCase
{
    private const string DOCS = 'https://github.com/x/y/blob/main/docs/';

    public function testManualChaptersOpenInAppAndEverythingElseOnThePublishedDocs(): void
    {
        $extension = $this->extension(true);
        $functions = [];
        foreach ($extension->getFunctions() as $function) {
            self::assertInstanceOf(TwigFunction::class, $function);
            $callable = $function->getCallable();
            self::assertInstanceOf(Closure::class, $callable);
            $functions[$function->getName()] = $callable;
        }

        self::assertSame(['manual_href', 'manual_is_external', 'manual_chapter_path', 'manual_index_path', 'nowo_manual_breadcrumbs_template', 'nowo_manual_layout', 'nowo_manual_asset', 'nowo_manual_asset_package', 'nowo_manual_standalone_lightbox'], array_keys($functions));
        self::assertSame('@NowoManualKitBundle/layout.html.twig', $functions['nowo_manual_layout']());
        // Resolved by the `nowo_manual_kit` asset package (here on a CDN), never a hard-coded /bundles path.
        self::assertSame('https://cdn.example/manual/css/manual.css', $functions['nowo_manual_asset']('/css/manual.css'));
        self::assertSame('nowo_manual_kit', $functions['nowo_manual_asset_package']());
        self::assertFalse($functions['nowo_manual_standalone_lightbox']());
        self::assertSame('/manual', $extension->href('manual/README.md'));
        self::assertSame('/manual/02-admin#users', $extension->href('manual/02-admin.md#users'));
        self::assertFalse($extension->isExternal('manual/02-admin.md'));

        foreach (['DSN.md', 'manual/99-unlisted.md', 'manual/images/a.webp', 'product/SMS.md#x'] as $doc) {
            self::assertSame(self::DOCS . $doc, $extension->href($doc), $doc);
            self::assertTrue($extension->isExternal($doc), $doc);
        }
    }

    public function testEveryLinkGoesToThePublishedDocsWhenTheInAppManualIsOff(): void
    {
        $extension = $this->extension(false);

        self::assertSame(self::DOCS . 'manual/02-admin.md#users', $extension->href('manual/02-admin.md#users'));
        self::assertTrue($extension->isExternal('manual/README.md'));
    }

    public function testTheAssetHelperNeedsTheAssetComponent(): void
    {
        $routes    = new RouteCollection();
        $extension = new ManualLinkExtension(new ManualCatalog(dirname(__DIR__, 2) . '/Fixtures/manual'), new UrlGenerator($routes, new RequestContext()), standaloneLightbox: true);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('framework.assets');
        $extension->asset('css/manual.css');
    }

    /** 1.6: UiKit's breadcrumb partial (page contract) when UiKit is installed, the bundle's own otherwise. */
    public function testTheBreadcrumbTemplateIsUiKitsWhenInstalled(): void
    {
        $twig = new Environment(new ArrayLoader());
        self::assertSame(ManualLinkExtension::BREADCRUMBS, ManualLinkExtension::breadcrumbsTemplate($twig));

        $twig = new Environment(new ArrayLoader());
        $twig->addFunction(new TwigFunction('nowo_ui_partial', static fn (string $name, ?string $bundle = null): string => '@NowoUiKit/partials/_' . $name . '.' . $bundle . '.html.twig'));
        self::assertSame('@NowoUiKit/partials/_breadcrumbs.NowoManualKitBundle.html.twig', ManualLinkExtension::breadcrumbsTemplate($twig));
    }

    public function testLinksFollowThePageOrTheRequestLinkContext(): void
    {
        $requests  = new RequestStack();
        $extension = $this->extension(true, $requests);
        $functions = [];
        foreach ($extension->getFunctions() as $function) {
            $callable = $function->getCallable();
            self::assertInstanceOf(Closure::class, $callable);
            $functions[$function->getName()] = $callable;
        }
        $chapter = new ManualCatalog(dirname(__DIR__, 2) . '/Fixtures/manual')->find('01-using') ?? self::fail('fixture');

        // No request, no page variable: no context (1.19).
        self::assertSame('/manual', $functions['manual_index_path']([]));
        self::assertSame('/manual/01-using', $functions['manual_chapter_path']([], $chapter));

        // 1.20: the request's context when the page sets none.
        $requests->push(new Request([], [], [RequestAttributeLinkContextResolver::ATTRIBUTE => '/developer']));
        self::assertSame('/developer/manual', $functions['manual_index_path']([]));
        self::assertSame('/developer/manual/01-using', $functions['manual_chapter_path']([], $chapter));
        self::assertSame('/developer/manual/02-admin#users', $functions['manual_href']([], 'manual/02-admin.md#users'));
        self::assertFalse($functions['manual_is_external']([], 'manual/02-admin.md'));

        // The page's own variable wins: its context, or none when it says null.
        self::assertSame('/account/manual', $functions['manual_index_path'](['manual_link_context' => new ManualLinkContext('/account')]));
        self::assertSame('/manual/01-using', $functions['manual_chapter_path'](['manual_link_context' => null], $chapter));
        // ZVZ-3: a variable that is not a context falls back to the request's.
        self::assertSame('/developer/manual', $functions['manual_index_path'](['manual_link_context' => 'not-a-context']));

        // ZVZ-v-1: a URL value that makes no safe prefix: the links without a prefix (the manual's routes answer 404).
        $requests->push(new Request([], [], [RequestAttributeLinkContextResolver::ATTRIBUTE => '/organizations/{organization}', 'organization' => '@x']));
        self::assertSame('/manual', $functions['manual_index_path']([]));
    }

    public function testAHostTemplateUnderABadPlaceholderValuePrintsTheLinksWithoutAPrefix(): void
    {
        $requests = new RequestStack();
        $requests->push(new Request([], [], [RequestAttributeLinkContextResolver::ATTRIBUTE => '/organizations/{organization}', 'organization' => '@x']));
        $twig = new Environment(new ArrayLoader(['page.html.twig' => "{{ manual_index_path() }}|{{ manual_href('manual/02-admin.md#users') }}|{{ manual_chapter_path(chapter) }}"]), ['strict_variables' => true]);
        $twig->addExtension($this->extension(true, $requests));
        $chapter = new ManualCatalog(dirname(__DIR__, 2) . '/Fixtures/manual')->find('01-using') ?? self::fail('fixture');

        self::assertSame('/manual|/manual/02-admin#users|/manual/01-using', $twig->render('page.html.twig', ['chapter' => $chapter]));
    }

    private function extension(bool $inApp, ?RequestStack $requests = null): ManualLinkExtension
    {
        $routes = new RouteCollection();
        $routes->add('nowo_manual_index', new Route('/manual'));
        $routes->add('nowo_manual_chapter', new Route('/manual/{chapter}'));

        $packages = new Packages(null, ['nowo_manual_kit' => new UrlPackage('https://cdn.example/manual', new EmptyVersionStrategy())]);

        return new ManualLinkExtension(new ManualCatalog(dirname(__DIR__, 2) . '/Fixtures/manual'), new UrlGenerator($routes, new RequestContext()), self::DOCS, $inApp, packages: $packages, requests: $requests, linkContexts: new RequestAttributeLinkContextResolver());
    }
}
