# Architecture

## Table of contents

- [Layers](#layers)
- [Request flow](#request-flow)
- [Rendering pipeline](#rendering-pipeline)
- [Design rules](#design-rules)
- [Public ports and extension points](#public-ports-and-extension-points)
- [Standard Symfony and DDD hosts](#standard-symfony-and-ddd-hosts)

## Layers

| Layer | Namespace / path | Role |
| --- | --- | --- |
| Model | `Model` | `ManualChapter` (slug, group, audience, icon, title, path, tags, locale, translation state), `RenderedManualChapter` (html, toc), `TranslationState` |
| Catalog | `Catalog` | `ManualCatalog`: reads `manifest.yaml`, resolves a chapter for a locale (source, translated, outdated, missing), titles, neighbours, `sourceHash()`. `TranslationAudit`: states and missing stable anchors per locale, `stamp()` |
| Rendering | `Render` | `ManualRenderer`: audience filter, CommonMark + GFM, link and image rewriting, sanitiser, DOM pass (stable anchors, figures), toc with section tags, cache |
| Access | `Security` | `ManualAccess`: `role` (readers) and `admin_role` through the authorisation checker |
| Audiences | `Audience` | 1.13: `ManualAudiences` (named audiences, default audience, roots; immutable config), `ManualRoot`, `ManualReader` (root + audiences held, built per request), `ManualReaderResolver` (`isGranted()` per audience), `ManualRootResolver` (root of a request: route, firewall), `AudienceManifestValidator` (unknown names fail the build) |
| HTTP | `Controller` | `ManualController`: index, chapter, `.md` redirect, sandboxed images |
| Twig | `Twig`, `Resources/views` | `ManualLinkExtension` (`manual_href`, `manual_is_external`, `nowo_manual_layout`, `nowo_manual_asset`, `nowo_manual_asset_package`, `nowo_manual_standalone_lightbox`); `chapter.html.twig`, `layout.html.twig` |
| Console | `Command` | `nowo:manual:check [--strict]`, `nowo:manual:stamp <locale> <chapter>` |
| Search | `Search` | `ManualSearchText` (folding, every word matches title or tags); `ManualSearchProvider` (SearchKit SPI, registered only when SearchKit is installed); 1.18: `ManualSearchChapters` (the chapters a search or a host retriever reads: request locale, then `search.fallback_locales`, access rules applied) over the optional `MultiLocaleManualCatalogInterface` port |
| Settings | `Settings` | 1.16: `ManualKitConfigProviderInterface` (runtime settings port) and its providers, `ManualKitSettings` (declared settings), `MachineTranslationSettings` (validation, fail closed), the `manual_kit` Instance Settings section |
| DI | `DependencyInjection` | Flat configuration tree → `nowo_manual_kit.*` parameters, Twig paths pass (`@NowoManualKitBundle`, app overrides first) |
| Browser | `Resources/assets/stimulus-peers`, `Resources/assets/src`, `Resources/public` | `manual_lightbox_controller.ts` (opt-in Stimulus peer); `manual-lightbox.ts` → Vite IIFE `public/js/manual-lightbox.js` (standalone lightbox); `public/css/manual.css`; all served through the `nowo_manual_kit` asset package |

## Request flow

1. `GET /manual/02-dashboard` → `ManualController::chapter()`.
2. 1.13: `ManualRootResolver::forRoute()` → the route's root (404 when not served in the request's firewall), then
   `ManualReaderResolverInterface::reader($root)` → the reader (root + audiences held), or 403 / 401 (through the
   firewall's entry point) when the user may not open the root (`ManualAccess::canRead()` for the default root).
3. `ManualCatalog::find('02-dashboard', $request->getLocale())` → the chapter resolved for the locale. Unknown slug,
   the home slug, or a chapter the reader may not see (`ManualAudiences::canSee()`: one held audience on every level;
   then the host's per-chapter rule) → 404.
4. `ManualRenderer::renderFor($chapter, $reader)` (cached) and the chapters the reader may open for the sidebar and the
   pager, then the configured template.

The slug in the URL is only compared with the manifest's slugs; the file path always comes from the catalog. Images
use `basename()` of a name restricted by the route requirement.

## Rendering pipeline

1. Read the resolved file (translation or source).
2. `audiencesFiltered()`: keep the blocks naming an audience the reader holds, drop the others, always drop `github`
   blocks; cut at a stray marker unless the reader holds every audience of the root (fail closed).
3. Remove the leading `# Title` (after any comment such as the translation marker).
4. CommonMark (core, GFM, heading permalinks, attributes); on `DocumentParsedEvent`, rewrite links (chapters → routes,
   admin chapters → plain text for members, other docs → `docs_url`) and images (→ the image route, intrinsic size,
   portrait class, lazy loading).
5. Symfony HtmlSanitizer (safe elements plus `kbd`; http(s) / mailto links; ids on headings and anchors).
6. DOM pass (`Dom\HTMLDocument`, only when the HTML has images or `<a id>`): stable anchors become heading ids, image-only
   paragraphs become figures or galleries.
7. Table of contents from `h2` – `h4`, with the `<!-- tags: … -->` under each heading.

The cache key holds the renderer version, slug, locale, translation state, reader (1.13: root and sorted audiences),
file mtime and size, manifest mtime and the router base URL.

## Design rules

- Only listed chapters are served; no request path reaches the filesystem.
- Members never receive admin content: chapters 404, blocks removed before parsing, links unwrapped.
- Every rendered page goes through the sanitiser; the lightbox writes captions with `textContent`.
- Stateless services only (FrankenPHP worker mode); rendered chapters live in the cache pool, not in properties.
- The manual stays a valid GitHub manual: every construct the bundle reads (stable anchors, audience and tags comments,
  `../` links from translation folders) is plain Markdown / HTML that GitHub renders or hides.

## Public ports and extension points

| Port | Default implementation | Purpose |
| --- | --- | --- |
| `Catalog\ManualCatalogInterface` | `Catalog\ManualCatalog` | Chapters, navigation, locales and the files behind them (reads `manifest.yaml`). |
| `Render\ManualRendererInterface` | `Render\ManualRenderer` | Renders a chapter to sanitised HTML plus its table of contents. |
| `Security\ManualAccessInterface` | `Security\ManualAccess` | Who may read and who is admin. |
| `Security\ManualChapterAccessCheckerInterface` | `Security\AllowAllManualChapterAccessChecker` | Per-chapter rule of the host. |
| `Audience\ManualReaderResolverInterface` | `Audience\ManualReaderResolver` | 1.13: the reader of a root (its audiences for the current user). |
| `Render\ReaderAwareManualRendererInterface` | `Render\ManualRenderer` | 1.13: renders a chapter for a reader (root + audiences). |
| `Translation\MachineTranslatorInterface` | none (`machine_translation.provider`) | Machine translation provider. |
| `Settings\ManualKitConfigProviderInterface` | `Settings\FallbackManualKitConfigProvider` (bundle configuration), or `Settings\ManualKitConfigResolver` with `settings.instance_settings: true` | 1.16: runtime settings of the providers (key, URL, timeouts, formality), read on every request; the bundle validates and clamps them. |
| `Redirect\ChapterRedirectsInterface` | `Redirect\ChapterRedirectMap` | 1.11: chapters and anchors that moved; compiled at container build from `redirects` + the manifest's `redirects:` file. |

All ports take and return scalars and bundle value objects (`ManualChapter`, `RenderedManualChapter`); no Doctrine or
HTTP type appears in them. Each interface is aliased to its default service, and every bundle consumer type-hints the
interface, so aliasing it to your own service replaces the default everywhere:

```yaml
services:
  App\Manual\DatabaseManualCatalog: ~
  Nowo\ManualKitBundle\Catalog\ManualCatalogInterface:
    alias: App\Manual\DatabaseManualCatalog
```

`ManualCatalog::MANIFEST`, `::SLUG`, `::TRANSLATION_MARKER`, `::sourceHash()` and `ManualRenderer::audienceFiltered()`
stay on the default classes. Replacements must stay stateless (worker mode, kernel not reset).

## Standard Symfony and DDD hosts

- **Standard Symfony host:** set `nowo_manual_kit.directory`, import the routes and keep the default services.
- **DDD / hexagonal host:** the bundle has no entities, mapping or events; the manual is files. Plug your own access
  rules through `ManualAccessInterface` / `ManualChapterAccessCheckerInterface` (an adapter over your authorization
  port), and, if chapters live elsewhere, implement `ManualCatalogInterface` (and `ManualRendererInterface` when you
  render yourself) in your infrastructure layer and alias the ports.
