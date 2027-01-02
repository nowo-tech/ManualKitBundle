<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Twig;

use LogicException;
use Nowo\ManualKitBundle\Audience\ManualAudiences;
use Nowo\ManualKitBundle\Audience\ManualRoot;
use Nowo\ManualKitBundle\Audience\ManualRootResolver;
use Nowo\ManualKitBundle\Catalog\ManualCatalogInterface;
use Nowo\ManualKitBundle\DependencyInjection\Configuration;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Routing\InvalidLinkContextValueException;
use Nowo\ManualKitBundle\Routing\ManualLinkContext;
use Nowo\ManualKitBundle\Routing\ManualLinkContextResolverInterface;
use Nowo\ManualKitBundle\Routing\ManualRoutes;
use Override;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

use function array_key_exists;
use function is_callable;
use function is_string;

/**
 * `manual_href('manual/05-admin.md#users')`: the in-app chapter when `in_app` is on and the chapter is in the
 * manifest, the published copy (`docs_url` + path) otherwise; `manual_is_external()` says which one it is.
 * `manual_chapter_path(chapter)` (1.6) is a chapter's URL by its place in the tree and
 * `nowo_manual_breadcrumbs_template()` (1.6) the breadcrumb partial (UiKit's when installed).
 * `nowo_manual_layout()`, `nowo_manual_asset()` and `nowo_manual_asset_package()` serve the bundle's own chapter
 * template; published files resolve through the `nowo_manual_kit` asset package (REQ-ASSETS-004), and
 * `nowo_manual_standalone_lightbox()` says whether the template loads the self-contained lightbox script.
 *
 * 1.13: links are built in a manual root — the page's `manual_root` variable (set by the chapter pages), else the root
 * of the request ({@see ManualRootResolver}: its firewall's), else the default one. `manual_index_path()` is the root's
 * index; `manual_href()` only opens chapters of that root in the app (the published copy otherwise).
 *
 * 1.20: the links carry the page's link context ({@see ManualLinkContext}) — its `manual_link_context` variable (set by
 * the chapter pages, null for none), else the request's ({@see ManualLinkContextResolverInterface}), else none.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class ManualLinkExtension extends AbstractExtension
{
    /** 1.6: the breadcrumb partial used without UiKit. */
    public const string BREADCRUMBS = '@NowoManualKitBundle/_breadcrumbs.html.twig';

    /**
     * Receives the catalog, router and link settings used by the manual Twig functions.
     */
    public function __construct(
        private readonly ManualCatalogInterface $catalog,
        private readonly UrlGeneratorInterface $urls,
        private readonly string $docsUrl = '',
        private readonly bool $inApp = true,
        private readonly string $layout = '@NowoManualKitBundle/layout.html.twig',
        private readonly ?Packages $packages = null,
        private readonly bool $standaloneLightbox = false,
        private readonly ?RequestStack $requests = null,
        private readonly ManualAudiences $audiences = new ManualAudiences(),
        private readonly ManualRootResolver $roots = new ManualRootResolver(),
        private readonly ?ManualLinkContextResolverInterface $linkContexts = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('manual_href', fn (array $context, string $doc): string => $this->href($doc, $this->contextRoot($context), $this->contextLinks($context)), ['needs_context' => true]),
            new TwigFunction('manual_is_external', fn (array $context, string $doc): bool => $this->isExternal($doc, $this->contextRoot($context)), ['needs_context' => true]),
            new TwigFunction('manual_chapter_path', fn (array $context, ManualChapter $chapter): string => $this->chapterPath($chapter, $this->contextRoot($context), $this->contextLinks($context)), ['needs_context' => true]),
            new TwigFunction('manual_index_path', fn (array $context): string => $this->indexPath($this->contextRoot($context), $this->contextLinks($context)), ['needs_context' => true]),
            new TwigFunction('nowo_manual_breadcrumbs_template', self::breadcrumbsTemplate(...), ['needs_environment' => true]),
            new TwigFunction('nowo_manual_layout', fn (): string => $this->layout),
            new TwigFunction('nowo_manual_asset', $this->asset(...)),
            new TwigFunction('nowo_manual_asset_package', static fn (): string => Configuration::ALIAS),
            new TwigFunction('nowo_manual_standalone_lightbox', fn (): bool => $this->standaloneLightbox),
        ];
    }

    /**
     * URL of a file the bundle publishes (`css/manual.css`), through the `nowo_manual_kit` asset package — the same as
     * `asset('css/manual.css', 'nowo_manual_kit')`.
     */
    public function asset(string $path): string
    {
        if (!$this->packages instanceof Packages) {
            throw new LogicException('nowo_manual_asset() needs the Asset component: keep framework.assets enabled.');
        }

        return $this->packages->getUrl(ltrim($path, '/'), Configuration::ALIAS);
    }

    /**
     * 1.6: the URL of a chapter by its place in the tree (`/manual/guide/install` for a child; the index for the home
     * page) — what templates print instead of `path('nowo_manual_chapter', {chapter: …})`. 1.13: in a manual root
     * (null: the request's). 1.20: under a link context (null: none).
     */
    public function chapterPath(ManualChapter $chapter, ?ManualRoot $root = null, ?ManualLinkContext $links = null): string
    {
        return ManualRoutes::generate($this->urls, $chapter, [], $root ?? $this->currentRoot(), $links);
    }

    /**
     * 1.13: the URL of a manual root's index (null: the request's root) — what templates print instead of
     * `path('nowo_manual_index')`. 1.20: under a link context (null: none).
     */
    public function indexPath(?ManualRoot $root = null, ?ManualLinkContext $links = null): string
    {
        return ManualRoutes::url($this->urls, ($root ?? $this->currentRoot())->routeName(ManualRoutes::INDEX), [], $links);
    }

    /**
     * 1.6: the template of a nested chapter's breadcrumb — UiKit's `breadcrumbs` partial (page contract, themed once
     * by the host) when UiKit is installed, the bundle's own partial with the same markup otherwise.
     */
    public static function breadcrumbsTemplate(Environment $twig): string
    {
        $partial  = $twig->getFunction('nowo_ui_partial');
        $callable = $partial?->getCallable();
        $template = is_callable($callable) ? $callable('breadcrumbs', 'NowoManualKitBundle') : null;

        return is_string($template) ? $template : self::BREADCRUMBS;
    }

    /**
     * Returns the in-app URL of a manual document link, or the external docs URL when it is not served in the app.
     */
    public function href(string $doc, ?ManualRoot $root = null, ?ManualLinkContext $links = null): string
    {
        return $this->inAppPath($doc, $root ?? $this->currentRoot(), $links) ?? $this->docsUrl . $doc;
    }

    /**
     * Whether a manual document link points outside the app.
     */
    public function isExternal(string $doc, ?ManualRoot $root = null): bool
    {
        return $this->inAppPath($doc, $root ?? $this->currentRoot()) === null;
    }

    /**
     * The page's `manual_root` variable (chapter pages), or null.
     *
     * @param array<string, mixed> $context
     */
    private function contextRoot(array $context): ?ManualRoot
    {
        $root = $context['manual_root'] ?? null;

        return $root instanceof ManualRoot ? $root : null;
    }

    /**
     * 1.20: the page's `manual_link_context` variable when the page sets it (chapter pages; null: none), else the link
     * context of the current request (also for a variable that is not a context; none when a placeholder value of the
     * request makes no safe prefix). Read per call (no memo).
     *
     * @param array<string, mixed> $context
     */
    private function contextLinks(array $context): ?ManualLinkContext
    {
        $links = $context['manual_link_context'] ?? null;
        if ($links instanceof ManualLinkContext) {
            return $links;
        }
        if (array_key_exists('manual_link_context', $context) && $links === null) {
            return null;
        }
        // ZVZ-3: no page variable, or one that is not a context: the request's.
        $request = $this->requests?->getCurrentRequest();
        try {
            return $request instanceof Request ? $this->linkContexts?->linkContext($request) : null;
        } catch (InvalidLinkContextValueException) {
            // ZVZ-v-1: Twig would turn an HTTP exception into a 500 on a host page; the original addresses stay guarded
            // by the manual itself, whose own routes answer 404 for such a request.
            return null;
        }
    }

    /**
     * 1.13: the root of the current request (its firewall's), else the default root. Read per call (no memo).
     */
    private function currentRoot(): ManualRoot
    {
        return $this->roots->resolve($this->requests?->getCurrentRequest()) ?? $this->audiences->defaultRoot();
    }

    private function inAppPath(string $doc, ManualRoot $root, ?ManualLinkContext $links = null): ?string
    {
        // 1.6: `manual/guide/install.md` (the file of a nested chapter, up to two folders down) too.
        if (!$this->inApp || preg_match('/^manual\/((?:[A-Za-z0-9-]+\/){0,2})([A-Za-z0-9-]+)\.md(#[A-Za-z0-9_-]*)?$/', $doc, $match) !== 1) {
            return null;
        }
        $chapter = $this->catalog->find($match[2]);
        if (!$chapter instanceof ManualChapter || ($match[1] !== '' && $chapter->folder . '/' !== $match[1]) || !$this->audiences->belongsTo($chapter, $root)) {
            return null;
        }

        return ManualRoutes::generate($this->urls, $chapter, [], $root, $links) . ($match[3] ?? '');
    }
}
