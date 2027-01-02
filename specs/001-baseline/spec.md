# Feature Specification: ManualKitBundle baseline (100% code coverage)

**Feature Branch**: `001-baseline`  
**Created**: 2026-10-23  
**Status**: Active  
**Input**: GitHub Spec Kit baseline documenting 100% of production code in `src/` (REQ-SPECKIT-001).

**Related docs**: [`docs/USAGE.md`](../../docs/USAGE.md), [`docs/CONFIGURATION.md`](../../docs/CONFIGURATION.md), [`docs/SECURITY.md`](../../docs/SECURITY.md)  
**Code inventory (traceability)**: [`code-inventory.md`](code-inventory.md)

---

## Summary

**Package**: `nowo-tech/manual-kit-bundle`  
**Configuration root**: `nowo_manual_kit`

An in-app product manual served from the Markdown of `docs/manual/` (the same files GitHub renders): a manifest of
chapters with audiences, one folder per translation locale with stale-translation detection, stable anchors, figures
with a lightbox, an optional SearchKit provider, machine translation of missing chapters (1.1) and source-only
chapters taken from other files of the docs root such as the CHANGELOG (1.2).

## User Scenarios & Testing

### User Story 1 — Read the manual in the app (Priority: P1)

**Independent Test**: sign in, open `/manual`: the chapters of `manifest.yaml` in order, the home page, a chapter with
its "On this page" list, previous / next links, figures served from `images/`.

**Acceptance Scenarios**: an unlisted file is never served (404); an `audience: admin` chapter is a 404 for members and
its links render as plain text; `<!-- audience: admin -->` blocks are dropped for members and fail closed.

### User Story 2 — Translate it (Priority: P1)

**Independent Test**: add `docs/manual/es/02-dashboard.md`, stamp it, change the source: the chapter shows an
outdated notice; `nowo:manual:check --strict` fails until it is updated and stamped again.

### User Story 3 — Find it (Priority: P2)

**Independent Test**: with SearchKit installed, the header search lists chapters and sections by title and tags,
case- and accent-insensitive, among the chapters the viewer may read.

### User Story 4 — Machine-translate missing chapters (Priority: P3)

**Independent Test**: configure DeepL or LibreTranslate, run `nowo:manual:translate es`: missing / outdated chapters
are written with the machine marker and stamped; reviewed files are kept unless `--force`.

### User Story 5 — Serve the CHANGELOG (Priority: P3)

**Independent Test**: manifest row `{ slug: changelog, file: ../CHANGELOG.md, audience: admin, toc_depth: 2 }`: the
file is served as a source-only chapter, its relative links resolve from its own folder, only `##` headings are
listed in "On this page", and translation commands skip it.

## Requirements

### Bundle & DI

- **FR-BUNDLE-001** `NowoManualKitBundle` registers the extension (alias `nowo_manual_kit`) and `TwigPathsPass`.
- **FR-CFG-001** `Configuration`: `directory`, `source_locale`, `locales`, `role`, `admin_role`, `docs_url`, `in_app`,
  `template`, `layout`, `standalone_lightbox`, `cache`, `machine_translation.*` (`provider`, `api_key`, `url`,
  `timeout`, `max_duration`, `formality`, `languages`, `glossary_domains`). Strict tree (REQ-SF-006): unknown keys,
  empty paths / `admin_role`, malformed locales, non-`http(s)` URLs, providers without their key / URL and timeouts
  below 1 s fail the compile with the path and the allowed values.
- **FR-CFG-002** `NowoManualKitExtension` + `services.php`: `nowo_manual_kit.*` parameters, cache pool, Twig extension
  wiring (asset packages, standalone lightbox flag), machine-translation provider with its timeouts and the logger.
- **FR-CFG-003** `NowoManualKitExtension::prepend()`: asset package `nowo_manual_kit` → `/bundles/nowomanualkit`
  (REQ-ASSETS-004).

### Catalog

- **FR-CAT-001** `ManualCatalog`: manifest parsing, slugs, audiences, groups, tags, titles, locales, translation
  states, neighbours, external files limited to the docs root (1.2), `include` globs / folders and manifest problems
  instead of exceptions (1.3).
- **FR-CAT-002** `TranslationAudit`: per-locale states, missing stable anchors, stamping (never external chapters).

### CLI

- **FR-CMD-001** `nowo:manual:check` (`--strict`, `--sources`): missing / outdated translations, missing anchors,
  manifest problems.
- **FR-CMD-002** `nowo:manual:stamp`: records the source hash a translation was made from.
- **FR-CMD-003** `nowo:manual:translate` (`--chapter`, `--force`, `--dry-run`): machine-translates missing / outdated
  chapters through the configured provider.

### HTTP & security

- **FR-HTTP-001** `ManualController` + `routes.php`: index, chapter, `.md` alias redirect, member image allowlist.
- **FR-SEC-001** `ManualAccess`: `role` / `admin_role` checks; admin content fails closed.
- **FR-SEC-002** (1.9) `ManualAccessInterface` is the whole access policy as a port (reader, admin, per chapter); alias
  it to replace `ManualAccess`. `ManualChapterAccessCheckerInterface` adds a host rule per chapter (plan, tenant, flag)
  after the built-in admin-only rule; the default `AllowAllManualChapterAccessChecker` keeps the pre-1.9 behaviour.
  `ReadableChapters` (internal) applies the rule to a chapter list and refuses a chapter whose ancestor is refused.
- **FR-PORT-001** (1.10) `ManualCatalogInterface` (chapters and their files; default `ManualCatalog`) and
  `ManualRendererInterface` (sanitised HTML + table of contents; default `ManualRenderer`) are ports; the controller,
  search provider and Twig extension depend on them, so a host aliases either to its own service.

### Rendering & model

- **FR-RENDER-001** `ManualRenderer`: CommonMark + GFM + attributes, sanitising, audience filter, link rewriting (chapter
  routes, published copy for other docs, links of external chapters from their folder), images (no intrinsic size for
  SVG), figures / galleries, stable anchors, table of contents with `toc_depth`, cache.
- **FR-MODEL-001** `ManualChapter`, `RenderedManualChapter`, `TranslationState` (value objects).

### Search

- **FR-SEARCH-001** `ManualSearchProvider` (registered only with SearchKit): chapters and sections the viewer may read.
- **FR-SEARCH-002** `ManualSearchText`: case- and accent-insensitive all-words matcher; 1.15 `matchesAny()` /
  `words()` / `matchesWords()`: any of several alternatives, folded once per search.
- **FR-SEARCH-003** (1.15, host application spec 240 FR-037b) Synonyms: `ManualSearchProvider` matches `SearchQuery::terms()`
  (SearchKit's alternatives); `ManualSearch` (no SearchKit needed) is the matching for the header group and for a
  host's own search box (`search()` adds `ManualSynonymsInterface` alternatives in the request locale, `find()` takes
  given ones, ≤ 25 texts), with `ManualSearchHit` / `ManualSearchResult`; access rules unchanged (root, audiences,
  per-chapter rule, blocks); stateless.
- **FR-SEARCH-004** (1.15) `ManualSynonymsInterface` port; `SearchKitManualSynonyms` over SearchKit's
  `SynonymExpander`, wired by `ManualSynonymsPass` only when SearchKit is registered with
  `nowo_search_kit.synonyms.enabled` true and the host defines no alias; `conflict` with SearchKit `<1.8`.

- **FR-SEARCH-005** (1.18) `search.fallback_locales` (default empty): the manual search looks in the request locale,
  then in each fallback locale, with one hit per chapter and section; `ManualSearchChapters` returns the chapters as
  `ManualSearchChapter` with the access rules applied once per chapter; `MultiLocaleManualCatalogInterface::allIn()` is
  an optional catalog port that reads the manifest once for all locales. A locale that is not configured, or listed
  twice, stops the container build.

### Images and catalog reads (1.17, 1.19)

- **FR-IMG-001** (1.17, 1.18) A chapter shown in a translation locale `L` uses `images/L/x` for `images/x` when that file
  exists, else the shared image; route `nowo_manual_image_locale` serves it only to a reader who may open a chapter of
  that locale that shows it, and a link out of `images/<locale>/` is refused.
- **FR-CAT-003** (1.19) `ManualCatalog` keeps its read of the manifest per instance, checks the files it depended on at
  every call (so a long-running worker never serves an old manifest or chapter) and implements `ResetInterface`.

### Tests

- **FR-TEST-001** The Vitest files `*.test.ts` under `src/Resources/assets` cover the browser behaviour; they are not
  runtime code.

### Twig

- **FR-TWIG-001** `ManualLinkExtension`: `manual_href()`, `manual_is_external()`, `nowo_manual_layout()`,
  `nowo_manual_asset()` (through the `nowo_manual_kit` asset package), `nowo_manual_asset_package()`,
  `nowo_manual_standalone_lightbox()`.
- **FR-TWIG-002** `TwigPathsPass`: `templates/bundles/NowoManualKitBundle` overrides first.
- **FR-TWIG-003** Views `layout.html.twig` (bare page) and `chapter.html.twig` (navigation, chapter, lightbox markup,
  `asset(…, 'nowo_manual_kit')` links, optional standalone script).
- **FR-TWIG-004** (1.8) `_macros.html.twig`: the chapter page macros in their own file, importable by a host template
  that extends `chapter.html.twig` or replaces `manual_nav`.

### Machine translation

- **FR-MT-001** `MarkdownTranslator`: sends only prose (paragraphs, headings, list items, table cells) to the
  provider in batches; keeps fenced code, `<a id>` anchors, HTML comments and HTML lines; writes the machine marker.
- **FR-MT-002** `MachineTranslatorInterface`: provider contract (texts in, same count out).
- **FR-MT-003** `DeepLTranslator` and `LibreTranslateTranslator`: provider requests with an idle `timeout` and a
  `max_duration` deadline (REQ-RUNTIME-001); start / success / failure logged without the key or the texts
  (REQ-OBS-001); transport errors and malformed answers end in a domain `RuntimeException`.
- **FR-MT-004** `UiGlossary`: UI labels of the configured translation domains replace bold labels in chapters.
- **FR-MT-005** (1.9) `MachineTranslatorPass`: with `machine_translation.provider: service`, the configured service must
  implement `MachineTranslatorInterface`, otherwise the container compile fails (no TypeError at `nowo:manual:translate`).
- **FR-MT-006** (1.16, REQ-RUNTIME-004) `Settings\ManualKitConfigProviderInterface`: the key, URL, timeouts and
  formality of the providers are read through this port on every request (default: bundle configuration; opt-in
  `settings.instance_settings`: the `manual_kit` Instance Settings section over it; host override by alias), validated
  and clamped by `MachineTranslationSettings` (missing / invalid value fails closed, never logged), a URL that is not
  the configured one guarded by `EndpointPolicy` (env-only host allowlists, global addresses only, pinned, no
  redirects), and declared in
  `ManualKitSettings::SETTINGS` (env-only: compile-time wiring).

### Chapter redirects (1.11, [spec 003](../003-chapter-redirects/spec.md))

- **FR-REDIR-001** `RedirectTarget`, `RedirectMapCompiler`, `CompiledRedirectMap`: every key and target is `slug` or
  `slug#anchor` (internal only: no URL, scheme or `//`, so no open redirect); a cycle stops the container build, chains
  collapse to the final target, an exact rule wins over the chapter rule, and the anchor lookups the client needs are
  precomputed per landing chapter.
- **FR-REDIR-002** `RedirectMapLoader`, `ChapterRedirectsInterface`, `ChapterRedirectMap`: the map comes from
  `nowo_manual_kit.redirects` and the manifest's `redirects:` entry, is read once when the container is built, is
  immutable afterwards (FrankenPHP worker, kernel reset false) and is a port a host can alias. A moved chapter answers
  301 in the request locale, after the access check of the target (no existence oracle).
- **FR-REDIR-003** `anchor-redirects.ts`, `manual-anchors.ts` and `public/js/manual-anchors.js`: the 301 adds
  `?moved_from=<old-slug>`, the chapter page prints the anchor map in `data-nowo-manual-anchors`, and the external,
  CSP-safe script moves the reader to the new anchor; without JavaScript the reader still lands on the new chapter.
- **FR-REDIR-004** `RedirectsCommand` (`nowo:manual:redirects`, `--strict`, `--file`): reports missing targets, chains,
  cycles, rules that never apply and old slugs still used in the host's link maps.

### Audiences and roots (1.13)

- **FR-AUD-001** `ManualAudiences`, `AudienceManifestValidator`, `AudienceCacheWarmer`: named audiences
  (`nowo_manual_kit.audiences`, `default_audience`; `member` and `admin` built in, `github` reserved) and the manual
  roots (`nowo_manual_kit.roots`) are immutable configuration; an audience named by the manifest or a chapter block
  that is not configured fails the container build and `cache:warmup` (deny by default).
- **FR-AUD-002** `ManualReader`, `ManualReaderResolverInterface`, `ManualReaderResolver`: the reader (root plus held
  audiences) is built per request, never kept in a service, and is the rendering cache key; the default resolver opens
  a root with its `role` and grants every other audience through `isGranted()`; without an authorization checker only
  `member` and `admin` are granted (fail closed).
- **FR-AUD-003** `ManualRoot`, `ManualRootResolver`, `ManualRouteLoader`: a root serves the chapters whose every level
  names one of its audiences, under its own route import (`type: nowo_manual`, routes `nowo_manual.<root>.<route>`,
  default `_nowo_manual_root` that a URL cannot set) and only inside its `firewalls`; no chapter, link, image or search
  result crosses roots.
- **FR-AUD-004** `ReaderAwareManualRendererInterface`, `ReaderRendering`, `ReaderAwareRendererPass`: the default
  renderer renders for a reader; with `roots` configured a renderer that is not reader-aware fails the container build,
  and at runtime a 1.12-style renderer is only used in the default root.

### Link context (1.20)

- **FR-LINK-001** `ManualLinkContext`, `ManualLinkContextResolverInterface`, `RequestAttributeLinkContextResolver`,
  `LinkContextAwareManualRendererInterface`: a host may mount the manual routes under several section prefixes. The
  link context of a request (the `_manual_link_context` route default, `{name}` placeholders filled from the request's
  own attributes, or the host's resolver) is a validated path prefix (at most 200 characters, 1 to 8 safe segments);
  every link, image, redirect and anchor map of the page carries it, and the rendering cache key holds it, so no
  section or tenant is served another one's rendering. Built per request, never kept in a service; without a context
  the links and cache keys are those of 1.19. A renderer that is not link-context aware is refused for a page with a
  context. Context renderings live `CONTEXT_TTL` (1 h); a placeholder value from the URL that makes no safe prefix is a
  404 on the manual's routes (host templates get the links without a prefix); the host authorizes the section segment before the manual (ZVZ-1, ZVZ-2).

### Assets

- **FR-ASSET-001** `public/css/manual.css`: manual layout, CSS custom properties `--nowo-manual-*`.
- **FR-ASSET-002** `stimulus-peers/manual_lightbox_controller.ts`: Stimulus lightbox the host registers as
  `nowo-manual-lightbox` (captions via `textContent`).
- **FR-ASSET-004** `stimulus-peers/motion.ts`: closing with an effect (`data-manual-closing` fade read from
  `--nowo-ui-motion-*`, real close on `transitionend` with a timer fallback, immediate with no transition).
- **FR-ASSET-003** `assets/src/register-lightbox.ts` + `assets/src/manual-lightbox.ts`: standalone entry that starts
  Stimulus and registers the peer.
- **FR-ASSET-005** (1.14, REQ-ASSETS-005) `assets/src/logger.ts`: each standalone entry (`manual-kit/lightbox`, `manual-kit/devices`, `manual-kit/anchors`) prints one `📦 [name] script loaded, build: <date> UTC` console line (build label from the committed `build-info.json`); `<html data-nowo-console="quiet">` or `globalThis.NOWO_CONSOLE = 'quiet'` silences it, and the level methods are no-ops unless debug is on.
- **FR-BUILD-001** `public/js/manual-lightbox.js`: Vite IIFE output of FR-ASSET-003 (`pnpm run build`; CI checks it is
  current).

### I18N

- **FR-I18N-001** UI strings in 7 locales (`NowoManualKitBundle.*.yaml`, domain `NowoManualKitBundle`).

### Requirements defined in feature specs

- **FR-TREE-001 to FR-TREE-007** (sub-pages): [spec 002](../002-sub-pages/spec.md).
- **FR-DEVICE-001 to FR-DEVICE-005** (device views): [spec 004](../004-device-views/spec.md).

## Key entities

- **Manifest** (`manifest.yaml`): ordered chapter rows (`slug`, `file`, `include`, `group`, `audience`, `tags`,
  `toc_depth`, `icon`, 1.6 `parent`).
- **ManualChapter**: a served chapter in a locale with its `TranslationState` (`source`, `translated`, `outdated`,
  `missing`); `external` marks a source-only file of the docs root (never translated).
- **RenderedManualChapter**: sanitised HTML + table of contents for one audience.

## Non-goals

- Editing the manual in the browser, a full-text index, PDF export.
- Serving any file that is not a listed chapter or an image of `images/`.
- Calling a translation provider from a web request (only the console command does).

## Assumptions

- The manual lives in the application repository (`docs/manual`) and is trusted content, still rendered through the
  sanitiser.
- The host provides Symfony Security (firewall) and, for the lightbox, either its own Stimulus build or
  `standalone_lightbox: true`.

## Success criteria

- **SC-001** 100% PHP line coverage gate (`make release-check`), TypeScript coverage gate ≥ 90% (100% today).
- **SC-002** Every file of `git ls-files src` (111: 103 production files and 8 test files) is mapped in
  [`code-inventory.md`](code-inventory.md); no `FR-SRC-*` placeholder.
- **SC-003** Invalid configuration fails the container compile with a message naming the path (`BundleBootTest`,
  `ConfigurationTest`).

## Validation commands

```bash
make release-check          # hygiene, assets build, QA, Igor, coverage gates, translations, demos, Vitest
make test-coverage-100      # PHP 100% line gate
make test-ts                # Vitest (100% today)
make assets                 # pnpm install + vite build (src/Resources/public/js/manual-lightbox.js)
```

## Links

- [`docs/SPEC-DRIVEN-DEVELOPMENT.md`](../../docs/SPEC-DRIVEN-DEVELOPMENT.md) — integrator stories and scope
- [`docs/SPEC-KIT.md`](../../docs/SPEC-KIT.md) — Spec Kit manual
- [`docs/INSTALLATION.md`](../../docs/INSTALLATION.md), [`docs/CONFIGURATION.md`](../../docs/CONFIGURATION.md),
  [`docs/USAGE.md`](../../docs/USAGE.md)
