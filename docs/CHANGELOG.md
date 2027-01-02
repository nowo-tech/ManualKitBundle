# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Table of contents

- [[Unreleased]](#unreleased)
- [[1.20.0] - 2027-01-02](#1200---2027-01-02)
  - [Added](#added)
  - [Changed](#changed)
- [[1.19.0] - 2026-12-20](#1190---2026-12-20)
  - [Changed](#changed-1)
  - [Dependencies](#dependencies)
- [[1.18.0] - 2026-12-19](#1180---2026-12-19)
  - [Added](#added-1)
  - [Changed](#changed-2)
  - [Documentation](#documentation)
- [[1.17.0] - 2026-12-18](#1170---2026-12-18)
  - [Added](#added-2)
  - [Changed](#changed-3)
- [[1.16.0] - 2026-11-30](#1160---2026-11-30)
  - [Added](#added-3)
  - [Changed](#changed-4)
  - [Dependencies](#dependencies-1)
  - [Changed](#changed-5)
- [[1.15.0] - 2026-11-26](#1150---2026-11-26)
  - [Added](#added-4)
  - [Changed](#changed-6)
- [[1.14.1] - 2026-11-26](#1141---2026-11-26)
  - [Fixed](#fixed)
- [[1.14.0] - 2026-11-23](#1140---2026-11-23)
  - [Added](#added-5)
- [[1.13.0] - 2026-11-21](#1130---2026-11-21)
  - [Added](#added-6)
  - [Changed](#changed-7)
  - [Tests](#tests)
- [[1.12.1] - 2026-11-17](#1121---2026-11-17)
  - [Fixed](#fixed-1)
- [[1.12.0] - 2026-11-17](#1120---2026-11-17)
  - [Added](#added-7)
  - [Tests](#tests-1)
- [[1.11.0] - 2026-11-17](#1110---2026-11-17)
  - [Added](#added-8)
  - [Tests](#tests-2)
  - [Fixed](#fixed-2)
  - [Changed](#changed-8)
  - [Documentation](#documentation-1)
- [[1.10.0] - 2026-11-13](#1100---2026-11-13)
  - [Added](#added-9)
  - [Changed](#changed-9)
  - [Tests](#tests-3)
- [[1.9.0] - 2026-11-10](#190---2026-11-10)
  - [Added](#added-10)
  - [Changed](#changed-10)
- [[1.8.0] - 2026-11-08](#180---2026-11-08)
  - [Added](#added-11)
- [[1.7.0] - 2026-11-07](#170---2026-11-07)
  - [Changed](#changed-11)
- [[1.6.0] - 2026-11-02](#160---2026-11-02)
  - [Added](#added-12)
- [[1.5.1] - 2026-10-30](#151---2026-10-30)
  - [Fixed](#fixed-3)
- [[1.5.0] - 2026-10-29](#150---2026-10-29)
  - [Added](#added-13)
  - [Changed](#changed-12)
- [[1.4.0] - 2026-10-28](#140---2026-10-28)
  - [Security](#security)
  - [Changed](#changed-13)
- [[1.3.0] - 2026-10-23](#130---2026-10-23)
  - [Added](#added-14)
  - [Changed](#changed-14)
- [[1.2.0] - 2026-10-23](#120---2026-10-23)
  - [Added](#added-15)
  - [Fixed](#fixed-4)
- [[1.1.0] - 2026-10-23](#110---2026-10-23)
  - [Added](#added-16)
- [[1.0.1] - 2026-10-23](#101---2026-10-23)
  - [Fixed](#fixed-5)
- [[1.0.0] - 2026-10-23](#100---2026-10-23)
  - [Added](#added-17)

## [Unreleased]

## [1.20.0] - 2027-01-02

### Added

- **Link context (MK-CACHE-LINK-CONTEXT)**: a host may import the manual routes more than once, under each section's
  prefix (`/customers/manual`, `/organizations/{uuid}/manual`), and every page then links under the prefix it was opened
  from. The link context is a validated path prefix (`Routing\ManualLinkContext`: at most 200 characters, 1 to 8 safe
  segments; anything else is refused) read per request from the `_manual_link_context` route default
  (`Routing\RequestAttributeLinkContextResolver`; `{name}` placeholders are filled from the request's own attributes,
  so `/organizations/{organization}` names the organization of the request) or from your own
  `Routing\ManualLinkContextResolverInterface`. Chapter links, images (and the check that a reader's chapters show
  them), the index, previous / next, breadcrumbs, the `.md` and moved-chapter redirects, the anchor maps and the Twig
  functions `manual_chapter_path()`, `manual_index_path()` and `manual_href()` all carry it.
- `Render\LinkContextAwareManualRendererInterface::renderInContext(chapter, reader, ?context)`, implemented by
  `ManualRenderer`. The rendering cache key holds the context (SHA-256 based, so a prefix taken from the URL cannot be
  crafted to collide with another tenant's entry): a chapter rendered under one prefix is never served under another,
  and two organizations never share an entry. Without a context the key and the HTML are those of
  1.19, so existing cache entries stay valid.
- Renderings under a link context live an hour (`ManualRenderer::CONTEXT_TTL`, 3600 s); without one, a day as
  before. The host must authorize the section or organization segment before the manual controller runs: the bundle
  does not check it, and each distinct prefix value adds cache entries.
- A placeholder value from the URL that makes no safe prefix (`Routing\InvalidLinkContextValueException`) answers 404
  on the manual's own routes; a host template calling `manual_href()`, `manual_chapter_path()` or `manual_index_path()`
  under such a request gets the links without a prefix. Give every placeholder a requirement at least as strict as `ManualLinkContext::PATTERN`. A page variable
  `manual_link_context` that is not a context falls back to the request's. Absolute router URLs (routes with a `host`
  or `schemes` requirement) get no prefix.
- `ManualRoutes::generate()` takes an optional link context; `ManualRoutes::url()` builds any manual route under one.
  A URL the host's router already generated under the prefix is left as it is (never prefixed twice).

### Changed

- Rebuilt `src/Resources/public/js` with the locked frontend toolchain (Vite 8.4.6); no source or behaviour change.

## [1.19.0] - 2026-12-20

### Changed

- 1.19 (MK-SCAN-MEMO): `ManualCatalog` keeps its read of `manifest.yaml` per instance — the resolved tree once, then
  the chapters of each locale once — so `find()`, `children()`, `neighbours()`, `ancestors()` and `visible()` stop
  parsing the manifest and resolving every chapter file on each call. Every call first checks the files the read
  depended on (the manifest by stat and content hash; each chapter file, each translation file of the asked locale,
  whether there or not, each external file and each `include` folder by stat — with a wildcard folder segment, the
  folder above it and every folder it expands to) and reads again when one changed; a file whose modification or
  change time is in the last two seconds is checked again on the next call (times are whole seconds; the change time
  catches copies that keep an old modification time). A file removed between two checks is read again without a
  warning. A long-running worker
  (FrankenPHP worker mode, kernel kept and never reset) therefore never serves an old manifest or chapter. Measured with
  118 chapters and 7 locales: `find()` on a kept read 0.23 ms (source) / 0.46 ms (a translated locale), against 5.9 ms /
  6.3 ms for a fresh read.
- 1.19: `ManualCatalog` implements `Symfony\Contracts\Service\ResetInterface` (autoconfigured `kernel.reset`):
  `services_resetter` drops the kept read between requests when the host resets services. The class is no longer
  `readonly` (its constructor properties still are); it stays `final`.
- 1.19 (MK-SCAN-MEMO): `nowo:manual:redirects` reads the chapters of every locale once per run (`allIn()`, or `all()`
  per locale for a host catalog without `MultiLocaleManualCatalogInterface`) and looks each Markdown link up in that
  map instead of calling `find()` per link; the administrators' rendering of a link target is kept for the run (a local
  of the command, dropped when it ends, never shared with HTTP requests). 4,000 link lookups: about 28 s with 1.18,
  20 ms now.
- 1.19: `ManualCatalog::problems()` builds the source chapters again on each call (not kept), so a translation file
  linked out of the manual is reported as soon as it appears.

### Dependencies

- 1.19: `symfony/service-contracts` `^3.5` required directly (it was already installed through FrameworkBundle).

## [1.18.0] - 2026-12-19

### Added

- 1.18: `search.fallback_locales` (default `[]`: unchanged). The manual search (`ManualSearch`, the SearchKit "Manual"
  group) looks in the request locale first, then in each fallback locale, with one hit per chapter and per section
  (URL and anchor) and the request locale's first. Each locale must be `source_locale` or a configured locale, listed
  once; anything else stops the container build.
- 1.18: `ManualSearchHit::$locale` (the language of the matched text) and `$fallback` (that language is not the
  request's, only with fallback locales). The SearchKit group shows a neutral badge with the locale (`EN`) on those rows.
- 1.18: `Search\ManualSearchChapters::readable(reader, ?locale)`: the chapters a search looks in (request locale, then
  the fallback locales, as `ManualSearchChapter` with `rank` and `fallback`), with the audiences and the host's
  per-chapter rule applied once per chapter for every locale. A retriever of the host application (an "ask the manual"
  assistant) reads the same list as the search.
- 1.18: optional port `Catalog\MultiLocaleManualCatalogInterface::allIn(locales)`, implemented by `ManualCatalog` with
  one read of `manifest.yaml` for all locales. With fallback locales the search reads the catalog once and calls
  `ManualAccessInterface::canReadChapter()` once per chapter, whatever the number of locales; a host catalog without
  the port is read once per locale.

### Changed

- 1.18 (ZMX-I2): a localized image must stay inside its own `images/<locale>/` folder. A symbolic link from
  `images/es/x.webp` to another file of `images/` is no longer served under `/images/es/…` (404); the chapter shows the
  shared `images/x.webp` instead.

### Documentation

- 1.18 (ZMX-I1): 1.17.0 kept `ManualRenderer::VERSION` at `3` on purpose. Its cache key gained the
  `locale-images` component, so every chapter cached by 1.16 missed once after the upgrade.
- 1.18 (ZMX-I4, ZMX-I5): replacing a screenshot in place keeps the cached width / height until the entry expires
  (deploy it under a new name or clear the pool), and every file under `images/` may be served to a reader who opens
  every chapter: keep drafts out of `images/`.

## [1.17.0] - 2026-12-18

### Added

- 1.17: localized manual images. A chapter shown in a translation locale `L` uses `images/L/x.webp` for its `images/x.webp`
  (the Markdown does not change: translated chapters keep `../images/x.webp`) when that file exists inside `images/`;
  otherwise it keeps the shared English `images/x.webp`. New route `nowo_manual_image_locale`
  (`/images/{locale}/{file}`, next to `nowo_manual_image`): the locale must be a configured translation locale, a reader
  only gets images shown by a chapter of that locale they may open, and a link out of `images/` is refused. A phone
  companion (`x.phone.webp`) is looked up in the folder of the picked image first, then in `images/`. The rendered-chapter
  cache key includes the mtime of `images/<locale>/`. No new configuration key: the folder is the convention
  ([CONFIGURATION](CONFIGURATION.md#localized-images)).

### Changed

- Dependency updates (2026-12) and the code/test fixes the new tool versions require; no runtime change.
- Demo: Symfony 8.2.

## [1.16.0] - 2026-11-30

<a id="added-unreleased"></a>
### Added

- **Runtime settings through a provider port (REQ-RUNTIME-004, wave 1).** `Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface::current(): ManualKitConfig`
  serves the machine translation key (secret), URL, timeouts and DeepL formality. The DeepL and LibreTranslate translators
  ask it on **every** request, so a changed value applies to the next request without a container rebuild or a worker
  restart. Default `FallbackManualKitConfigProvider` (the bundle configuration / `%env()%`, as in 1.15); with the new
  `settings.instance_settings: true` (opt-in, `nowo-tech/instance-settings-bundle` ^1.25) `ManualKitConfigResolver`
  reads the new `manual_kit` Instance Settings section (the key is an encrypted secret) over the configuration. A host
  replaces the source by aliasing the interface.
- `ManualKitSettings::SETTINGS`: the env-style settings in code (key, type, default, secret, env_only, env var,
  Instance Settings field), the same list as the new "Runtime settings" table of docs/CONFIGURATION.md. Compile-time
  wiring (`directory`, `docs_url`, `machine_translation.provider` / `service`) is env-only and never read from the
  database.
- `MachineTranslationSettings` validates and clamps every value a provider returns: `timeout` 1 – 600 s,
  `max_duration` `timeout` – 3600 s; a missing key (DeepL) or URL (LibreTranslate), a malformed key or URL, an unknown
  formality or a non-finite number throws `InvalidManualKitConfigException` before anything is sent (fail closed). The
  message and the new `error` log record name the setting, never the value; the key is masked in dumps.
- **Endpoint guard (audit ZFI-M1).** A provider URL that is not the configured one (stored in Instance Settings or
  returned by a host provider) must be `https://api.deepl.com` / `https://api-free.deepl.com` for DeepL, or a host in
  the new env-only `machine_translation.allowed_hosts` for LibreTranslate (https unless the env-only `allow_http`),
  and must resolve only to global addresses (private, loopback, link-local, CGNAT and reserved refused); the checked
  address is pinned for the request. Refusals fail closed before the key or a text is sent.
- Provider requests set `max_redirects: 0` (ZFI-L1). A failing settings source is logged with its exception class
  only (ZFI-I4). `ManualKitConfig` and `MachineTranslationSettings` refuse `serialize()` and give the masked view to
  `json_encode()` (ZFI-I1).
- `NowoManualKitBundle::TRANSLATION_DOMAIN`; `settings.manual_kit.*` labels in the 7 locales.

<a id="changed-unreleased"></a>
### Changed

- The translators no longer keep the key, URL, timeouts and formality fixed from the container build: the extension
  wires the config port instead (`$config` constructor argument, last and optional, so direct construction with the
  scalar arguments still works). An empty DeepL key or LibreTranslate URL resolved at runtime (e.g. an unset env var)
  now fails closed with a clear error instead of sending a request.
- `deepl` without `api_key` and `libretranslate` without `url` are accepted at build time with
  `settings.instance_settings: true` (the value may be stored there); the error is now reported on the
  `nowo_manual_kit` path.

<a id="dependencies-unreleased"></a>
### Dependencies

- Lock refreshed within the constraints (Symfony 8.2.0, twig/twig 3.31.1, twig/extra-bundle 3.31.0, PHPStan group,
  nowo-tech/phpstan-frankenphp 1.4.0, Rector 2.9.2); `vite` ^8.4.0, `@types/node` ^26.6.11, `typescript-eslint` ^8.74.0,
  `eslint` ^10.16.0 (Dependabot #65 – #72). Built assets rebuilt.
- `nowo-tech/instance-settings-bundle` ^1.25 in `require-dev` and `suggest`; `conflict` `<1.25`.

### Changed

- PHP 8.6: `composer.json` allows PHP below 8.7 (was below 8.6). CI adds a forward-compatibility workflow with a
  PHP 8.6 cell and a Symfony 8.2 cell (stable Symfony 8.2.0).

## [1.15.0] - 2026-11-26

### Added

- **Synonyms in the manual search** (Beacon spec 240 FR-037b). The SearchKit "Manual" group now matches the query
  through `SearchQuery::terms()` — the typed text and the synonym alternatives SearchKit's engine builds when its
  synonyms are on — instead of the typed text alone. Every word of at least one alternative must occur in the title or
  the tags (case and accents ignored, as before).
- `Search\ManualSearch`: the manual search as a service of its own, **usable without SearchKit** (the manual's own
  search box): `search(text, limit)` adds the alternatives of an optional `Search\ManualSynonymsInterface`, `find(texts,
  limit)` matches given alternatives (at most `ManualSearch::MAX_TEXTS` = 25). Results are `ManualSearchResult`
  (`hits`, `total`) of `ManualSearchHit` (`title`, `url`, `subtitle`, `icon`, `section`). `ManualSearchProvider`
  delegates to it (constructor unchanged).
- `Search\ManualSynonymsInterface` (`alternatives(text, ?locale): list<string>`), ManualKit's own port; alias it to
  your service, or let `Search\SearchKitManualSynonyms` back it: with SearchKit registered and
  `nowo_search_kit.synonyms.enabled` on (and no host alias), `DependencyInjection\Compiler\ManualSynonymsPass` wires
  SearchKit's `SynonymExpander` (its providers, locales and `max_terms`).
- `ManualSearchText::matchesAny()`, `words()` and `matchesWords()` (the query alternatives are folded once per search).

### Changed

- Access rules are unchanged: synonyms only widen what matches among the chapters, sections and blocks the reader may
  already open (root, audiences, the host's per-chapter rule). Tests assert that a synonym finds a section but never an
  admin chapter or section for a member, also through one kept-alive kernel (FrankenPHP worker mode).
- `composer.json`: `conflict` with `nowo-tech/search-kit-bundle` `<1.8` (`SearchQuery::terms()` and the synonyms are
  1.8.0); `require-dev` / `suggest` `^1.8`.
- Demo: the manual search page uses `ManualSearch` (no SearchKit query object).

## [1.14.1] - 2026-11-26

### Fixed

- The `📦 [name] script loaded` console banner now prints once per page, even when the script is loaded twice: per-name once-guard (a `Set` on `globalThis`) in `logger.ts`, with a Vitest test and rebuilt assets (REQ-ASSETS-005).

## [1.14.0] - 2026-11-23

### Added

- **Console**: each shipped script (`manual-lightbox.js`, `manual-anchors.js`, `manual-devices.js`) logs one line on load, `📦 [manual-kit/<script>] script loaded, build: 2026-11-23 14:05 UTC`, with the house `createBundleLogger`. The build time is read from the committed `build-info.json` (`{sourceHash, builtAt}`): it is reused while the sources are unchanged and renewed only when they change, so rebuilding unchanged sources never rewrites the committed assets (no wall-clock stamp, no user data). Quiet switch: `<html data-nowo-console="quiet">` or `globalThis.NOWO_CONSOLE = 'quiet'` prints nothing; the default is unchanged.

## [1.13.0] - 2026-11-21

### Added

- **Named audiences** (`nowo_manual_kit.audiences`): `name: role or security attribute`, checked with `isGranted()`
  (voters, role hierarchy), plus `default_audience` for chapters that name none. A manifest row names one or several
  (`audience: developer`, `audience: 'admin, developer'`, `audience: [user, customer]`) and so does a block
  (`<!-- audience: admin, developer -->`); a reader sees a chapter or block when they hold one of its audiences, and a
  child needs one audience of every level above it. `member` and `admin` stay built in; `admin_role` is an alias of
  `audiences.admin`.
- **Deny by default, loudly**: an audience the manifest or a chapter block names but the configuration does not, or a
  malformed manifest `audience`, stops the container build (the Markdown files are tracked for debug rebuilds); with a
  `directory` from an env var, the non-optional `AudienceCacheWarmer` fails `cache:warmup` instead. At runtime such a
  chapter or block is shown to nobody.
- **Per-reader filtering everywhere**: pages (404), navigation, previous / next, sub-pages, "On this page", links
  (plain text), images, anchor maps and the SearchKit group are filtered for the request's reader (`ManualReader`: the
  root and the audiences held). The rendering cache key holds the root and the sorted audiences.
- **Manual roots** (`nowo_manual_kit.roots`): other roots served from the same manifest — `audiences`, `role`, `home`,
  `firewalls` (required) — imported with the `nowo_manual` route type (`resource: <root>`), routes `nowo_manual.<root>.*`. A root
  takes its audiences out of the default root; chapters never cross roots (routes, links, images, search), a root is a
  404 outside its firewalls and in a firewall another root lists, and the SearchKit group answers for the root of the
  request's firewall. `default_firewalls` optionally pins the default root to its firewalls. With roots configured, a
  renderer that does not implement `ReaderAwareManualRendererInterface` fails the container build.
- Stray or nested audience markers: only a reader who holds every configured audience keeps the text after them (never
  a reader of a second root); the text after a stray `github` opening is dropped for everyone (it reached
  administrators since 1.0). The rendering cache key holds a hash of the audiences and roots configuration.
- Ports and services: `Audience\ManualReaderResolverInterface` (default `ManualReaderResolver`),
  `Render\ReaderAwareManualRendererInterface` (`ManualRenderer::renderFor()`), `Audience\ManualAudiences`,
  `Audience\ManualRootResolver`, `Routing\ManualRouteLoader`; `ManualChapter::audienceLevels()` / `audiences()`;
  Twig `manual_index_path()`; the chapter page variable `manual_root`.
- Demo: a `developer` audience (account `dev`, chapter *API for developers* with an `admin, developer` block) and the
  customer portal root at `/portal/help` (firewall `portal`, account `contact`), with PHPUnit and Playwright checks.

### Changed

- Demo: runs in UiKit's demo platform shell (`@NowoUiKit/demo_platform/layout.html.twig`, UiKit ^2.60): the demo declares itself in `templates/base.html.twig` (sign-in and user menu, locale pills and the manual in the aside from the shell), the pages use the page header and section cards, the demo's own masthead is gone, a demo-platform e2e spec checks the layout rules, the drawer and axe, and the README screenshots no longer show the Symfony toolbar.
- `admin_role` defaults to unset in the configuration tree (the extension still resolves it to `ROLE_ADMIN`); setting
  it and `audiences.admin` to different values fails the build.
- An unknown manifest `audience` (a typo such as `admins`) now stops the container build instead of making the chapter
  admin-only; at runtime the chapter is shown to nobody.
- `<!-- audience: member -->` blocks are shown to every reader of the default root (they were dropped for everyone).
- `ManualAccess::canReadChapter()` keeps the admin-only rule for chapters that only use `member` / `admin`; named
  audiences are checked by the bundle for the request's reader.
- The default chapter template links the breadcrumb root with `manual_index_path()`; `manual_chapter_path()`,
  `manual_href()` and `manual_is_external()` follow the page's root.

### Tests

- Kernel tests with two real firewalls: a reader per audience sees only their chapters and blocks in pages, the
  navigation, "On this page", links, images, previous / next and search; the portal root serves only `customer`
  chapters, and neither root is reachable from the other (routes, misplaced imports, links, images, search). A kept-alive
  kernel alternates readers of different audiences and roots (FrankenPHP worker mode, no reset). Build errors for every
  invalid audience configuration and unknown name, roots without firewalls and a renderer without `renderFor()`.
  Stray and nested markers in both roots (page, "On this page", search, images).

## [1.12.1] - 2026-11-17

### Fixed

- A render of the chapter within a second of a change to `images/` is cached for 2 seconds only (the folder's mtime has
  whole-second precision) (SV-D1).
- Desktop / phone views (audit SV): device markers inside inline code spans and raw HTML `<pre>` stay literal, as in
  fenced code, and no token text can reach the page (a safety net strips any left over after wrapping) (SV-L1).
- A device marker is a block marker only alone on its line at column 0: one in a table cell, a blockquote, a list item
  or after other text is dropped and its content stays shared, in place, instead of breaking the surrounding element;
  documented that device blocks wrap whole top-level blocks (SV-L2).
- The render cache key includes the modification time of `images/` when device views are enabled, so adding or removing
  a phone companion shows at once instead of after the cache expires (SV-L3).
- The code-fence placeholders carry the per-rendering token, so a NUL sequence in the chapter text cannot duplicate a
  fence (SV-I1).
- `CommentBlocks` documentation: audience markers are read anywhere, fences included (fail closed); device markers in
  code stay literal (SV-I2).
- `ManualController::image()` confines `images/` files to the directory by real path, so a symbolic link pointing out
  of it returns 404 (SV-I3).

## [1.12.0] - 2026-11-17

### Added

- Desktop / phone views of a chapter (symfony-beacon spec 231, D-20261117-21), behind `nowo_manual_kit.device_views`
  (`enabled: false` by default, `breakpoint: 768`, `image_suffix: '.phone'`). See
  [USAGE](USAGE.md#desktop-and-phone-views) and [CONFIGURATION](CONFIGURATION.md#device_views).
- `<!-- device: phone -->` … `<!-- /device -->` and `<!-- device: desktop -->` … `<!-- /device -->` blocks, parsed with
  the audience-block rules (one shared `CommentBlocks` parser). Content outside the blocks is shared. On GitHub both
  views show, with the block's own bold label. Unknown device names are rejected: their content is shared. Markers
  without a pair are dropped. Markers inside fenced code are kept as written.
- A Desktop / Phone switch on chapters that have device content (no switch on the others). It is a labelled group of
  buttons with `aria-pressed`, and works with the keyboard. The default comes from the viewport (phone below
  `breakpoint`). Each reader's choice is kept in `localStorage`, and a blocked storage is ignored. Switching needs no
  reload. The script is external, `js/manual-devices.js` (Vite IIFE from
  `src/Resources/assets/src/device-views.ts`), CSP-safe. The styles use UiKit tokens. "On this page" and the lightbox
  follow the view shown. New `device_views` chapter template variable, and `devices.*` labels in the seven catalogues.
- Phone companion images. `images/x.webp` gets a phone twin `images/x.phone.webp` when that file exists inside the
  manual's images directory. Inside a phone block the companion replaces the image.
- Search indexes both views. A hit inside a device block links to `?device=<view>#section`, and the page opens that
  view. `device` is checked against an allow-list.
- `nowo:manual:stamp` and `nowo:manual:translate` treat device blocks like any other content. The markers are kept and
  their text is translated.

### Tests

- `DeviceViewsBcTest` pins byte-for-byte 1.11.0 output (pages, search) with device views off, against golden files
  written on the v1.11.0 code (`tests/Fixtures/bc-1.11.0`).
- Renderer, controller, search, worker (kept-alive kernel), translation and configuration tests. Vitest covers the
  switch (100%). The demo enables device views on `03-guide/projects`, with a Playwright e2e for the switch
  (`devices.spec.ts`).

## [1.11.0] - 2026-11-17

### Added

- Chapter redirects (Beacon spec 231 T002): `nowo_manual_kit.redirects` and the manifest's `redirects:` entry (a YAML file of the manual directory or an inline mapping) map old paths to new ones, `old-slug: new-slug` and `'old-slug#anchor': 'new-slug#anchor'`. The map is compiled once when the container is built: targets are internal slugs only (an absolute URL, a scheme, `//`, a path or an empty anchor stops the build: no open redirect), cycles stop the build, chains are collapsed to one hop. See [CONFIGURATION](CONFIGURATION.md#redirects).
- `GET /manual/<old-slug>`, `/manual/<old-slug>.md`, the child routes and paths through a parent that moved answer **301** to the new chapter in the request locale. The target's access rules run before the redirect, so a reader who may not open it gets exactly the target's 404 (no existence oracle, the new slug of a hidden chapter is never revealed). The `#anchor` of a target is added only when the reader's rendering has it, so the id of an admin block never reaches a member. A chain stops at the first chapter that still exists, since an existing chapter always wins over a rule for its slug; the lint names the rules affected.
- `js/manual-anchors.js` (external, deferred, CSP-safe; Vite IIFE built from `src/Resources/assets/src/manual-anchors.ts`) and the `data-nowo-manual-anchors` attribute: the anchors of an old chapter (`?moved_from=<old-slug>`, added by the 301) and the moved sections of an existing chapter send the reader to the mapped anchor. Targets the reader may not open and anchors of blocks they cannot see are left out. New `anchor_redirects` chapter template variable.
- `nowo:manual:redirects` (`--strict`, `--file`, `--route-links`): missing target chapters and anchors, cycles and invalid targets (with `--file`), chains, rules that never apply, and old slugs still used in link maps such as UiKit `nowo_ui_kit.route_links`.
- `nowo:manual:redirects` also scans the links of every chapter, source and translations, and reports each one with its `file:line`. A link to an old slug or a moved anchor is a warning, and an error with `--strict`. A link to a chapter that does not exist, or to an anchor missing in the target chapter (looked up in the same locale), is an error. Links inside fenced code blocks and links that leave the manual are skipped. In-chapter links are not rewritten by the renderer.
- A page reached through a redirect (`?moved_from`) prints `<link rel="canonical">` to the chapter URL without the marker. Plain pages are unchanged.
- Port `Redirect\ChapterRedirectsInterface` (default `ChapterRedirectMap`, `fromRules()` for hosts that keep the map elsewhere) and VO `RedirectTarget` (REQ-ARCH-001).
- Demo: renamed chapters and a moved section in `demo/symfony8/docs/manual/redirects.yaml`.

### Tests

- Functional tests of the 301 (locale kept, `.md` and child routes, chains, access rules byte for byte), of the anchor map and of the lint command; unit tests of the compiler, loader and container wiring; Vitest for the anchor script; kept-alive worker test `WorkerRedirectsTest` (1,000 iterations, two users, two locales, memory bound).

### Fixed

- Every 301 the bundle answers now carries `Cache-Control: private, no-cache` explicitly. This covers the moved-chapter redirects and the `.md` and nested-chapter redirects that exist since 1.6. Before, a 301 sent without a session could be stored by a shared cache, although it depends on who asks: the access check runs first.
- `ManualRenderer::VERSION` is bumped to `2`, so chapters cached by an earlier version are rendered again.

- `ManualRenderer` no longer calls `filemtime()` on a missing `manifest.yaml`: a host `ManualCatalogInterface` serving chapters from a directory without a manifest renders normally (the cache key skips the manifest part).

### Changed

- CI and `make coverage-check`: the PHP line-coverage gate is now **100%** (was 99%). The suite is already at 100%; the gate only stops a regression from merging.
- docs: demo screenshots regenerated on the UiKit base style
- Sanitizer allows `tabindex` on anchors again: Symfony 8.2 html-sanitizer dropped it from the default allow-list, which stripped the heading permalink `tabindex="-1"` from the rendered chapters.

### Documentation

- Spec Kit baseline (REQ-SPECKIT-003): `specs/001-baseline` maps the 1.9 access ports, the 1.10 catalog / renderer ports, `MachineTranslatorPass`, `_macros.html.twig` and `motion.ts` (51/51 units).

## [1.10.0] - 2026-11-13

### Added

- Ports (REQ-ARCH-001 rule 1): `ManualCatalogInterface` and `ManualRendererInterface`, implemented by `ManualCatalog` and `ManualRenderer` and aliased in the container. Every bundle consumer (controller, search provider, Twig extension, commands, translation audit) type-hints the interfaces, so a host can serve chapters from another source or replace the renderer by aliasing the interface. Additive: the class ids still resolve and the constants and static helpers stay on the classes.
- `docs/ARCHITECTURE.md`: ports table and a "Standard Symfony and DDD hosts" section.

### Changed

- Demo uses the UiKit base style and FormKit forms (REQ-DEMO-014/015).

### Tests

- Tests: kept-alive worker test `WorkerKeptAliveKernelTest` (one kernel or container, never reset, 1,200 alternating iterations, memory bound) and `docs/FRANKENPHP-WORKER-AUDIT.md` refreshed for v1.9.0; no runtime change.

## [1.9.0] - 2026-11-10

Target 1.9.0: ports for DDD / hexagonal hosts (audit 2026-11-09, P2). See [UPGRADING](UPGRADING.md#to-190).

### Added

- **`machine_translation.provider: service`** + **`machine_translation.service`**: `nowo:manual:translate` uses your own
  `MachineTranslatorInterface` service (a translation gateway, another provider). `MachineTranslatorInterface` is now
  aliased to the configured provider (`nowo_manual_kit.machine_translator`).
- **`Security\ManualAccessInterface`** (`canRead()`, `isAdmin()`, `canReadChapter(ManualChapter)`), implemented by
  `ManualAccess` and aliased to it; the controller and the search provider depend on the interface.
- **`Security\ManualChapterAccessCheckerInterface`**: a per-chapter rule of the host (plan, tenant, feature flag),
  checked after the admin-only rule for navigation, previous / next, sub-pages, search and the page itself (404). A
  refused chapter hides its sub-pages. Default `AllowAllManualChapterAccessChecker` (no extra rule, as before).
  Once the host rule refuses a chapter, `/images/{file}` only serves an image shown in a chapter the viewer may open,
  for administrators too (audit KN-M-L1). The page routes always enforce `audience: admin` themselves, whatever
  `ManualAccessInterface` implementation is aliased (KN-M-L2).
- `machine_translation.service` is checked at container compile time: it must implement `MachineTranslatorInterface`
  (KN-M-I2).

### Changed

- Docs: new USAGE section "Using it from a DDD / hexagonal application" (where the bundle sits in a hexagonal host, the ports, events and DTOs to build an anti-corruption layer on, and the known limitations).

## [1.8.0] - 2026-11-08

Navigation groups and chapter page blocks, so a host page extends the bundle template instead of copying it (Beacon override B7 / MK-1). Audit: Appendix IL, Pass.

### Added

- `groups` option: order and labels of the chapter groups in the navigation (`[{key, label, translation_domain}]` or
  plain keys). Listed groups come first, the others follow in manifest order; groups with no readable chapter are left
  out. The chapter template receives the result as `groups`. Default `[]` keeps the manifest order and bundle labels.
- Chapter page blocks `manual_nav` (with `manual_nav_start`), `manual_body` (with `manual_body_start`) and
  `manual_aside`, so a host page extends the bundle template instead of copying it.
- `_macros.html.twig`: the `branch` (foldable sub-page tree) and `children` macros, importable from a host template.
  The default chapter page still renders byte for byte what 1.7 rendered (golden tests unchanged).

## [1.7.0] - 2026-11-07

### Changed

- **Lightbox motion:** the dialog and its backdrop open and close on UiKit's `--nowo-ui-motion-medium*`, `--nowo-ui-motion-scale` and easing tokens (own fallbacks: 200 ms in, 150 ms out, scale 0.98). The close button, a backdrop click and Escape wait for the fade before `dialog.close()`, with a timer if `transitionend` never fires. Reduced motion keeps an 80 ms fade with no movement; `html[data-motion="full"]` keeps the full effect. No `!important`.
- **Turbo:** running fades finish on `turbo:before-cache`, so that a cached page never holds a half-closed surface. Lightbox: audit finding HW-L5.
- **Development only, already on `main` since 1.6.0:** `ci.yml` alias `symfony/event-dispatcher-contracts:dev-main as 3.8.99`, wider `phpunit`, `igor-php` and `twig-cs-fixer` constraints, lock files. Nothing reaches a host.

## [1.6.0] - 2026-11-02

Sub-pages: chapters nest up to three levels (parent: in the manifest, files in sub-folders per locale), nested routes nowo_manual_child / nowo_manual_grandchild, inherited access that only narrows, tree navigation, breadcrumb, Parent › Child search, sub-folder translation tooling; flat manuals unchanged. See [UPGRADING](https://github.com/nowo-tech/ManualKitBundle/blob/v1.6.0/docs/UPGRADING.md#to-160).

Sub-pages: a chapter may sit under another one, up to three levels. See [UPGRADING](UPGRADING.md#unreleased).

### Added

- Manifest `parent: <slug>` (at most three levels: chapter → child → grandchild). Files may live in sub-folders
  (`guide/install.md`, translations in `es/guide/install.md`); an unknown parent, a cycle, a fourth level, the home page
  in the tree or a file outside the manual leave the branch out with a `problems()` entry.
- Routes `nowo_manual_child` (`/{parent}/{chapter}`), `nowo_manual_grandchild` (`/{grandparent}/{parent}/{chapter}`)
  and their `.md` redirects; a slug-only URL of a nested chapter redirects to its place in the tree. Existing routes
  and URLs are unchanged.
- A child inherits its parent's group and audience (narrowing only); hidden parents hide their branch (404, links as
  plain text).
- Chapter list with folded branches (the current one open), depth-first previous / next, "In this section" on parent
  pages and a breadcrumb on nested pages (UiKit's `breadcrumbs` partial when installed); template variables `ancestors`
  and `children`, Twig `manual_chapter_path()` and `nowo_manual_breadcrumbs_template()`.
- Search titles nested chapters "Parent › Child" (own tags, same access); `manual_href()` accepts
  `manual/<folder>/<slug>.md`; relative links and `../../images/…` resolve from sub-folders; translation check, stamp
  and machine translation walk the sub-folders.
- `ManualChapter::ancestors`, `ancestorTitles`, `folder`, `parent()`, `depth()`, `urlPath()`, `trailTitle()`;
  `ManualCatalog::children()` / `ancestors()`; `ManualRoutes`.
- Containment: top-level sources, translations and locale sub-folders that resolve (symbolic links) outside the
  manual are ignored with a problem, and stamp / translate never write through them; slugs no longer accept a
  trailing newline (`\z`); `guide/x.md` naming a hidden child kept at the manual root reads as plain text.
- Translations `breadcrumbs`, `children`, `nav.subpages` (7 locales). Demo: three-level example, search page,
  Playwright e2e with axe.

## [1.5.1] - 2026-10-30

Bundle routes are opt-in again: controllers are no longer autoconfigured, so a host's routing.controllers import does not expose them (REQ-SF-004 rule 7). See [UPGRADING](UPGRADING.md#to-151).

### Fixed

- **Manual routes registered without the route import:** on Symfony >= 7.3 the `#[Route]` attributes (plus `#[AsController]`) on the autoconfigured `ManualController` gave it the `routing.controller` tag, so the host's default `controllers: { resource: routing.controllers }` registered `nowo_manual_index`, `nowo_manual_chapter`, `nowo_manual_chapter_md` and `nowo_manual_image` without the host importing `@NowoManualKitBundle/Resources/config/routes.php`, and without its prefix (the manual landed on `/` and `/{chapter}`, shadowing host pages; `role` was still enforced). The controller is no longer autoconfigured and no longer carries `#[AsController]` (explicit `controller.service_arguments` tag); the routes exist only through the documented import (REQ-SF-004 rule 7). Regression test with a kernel that only loads `routing.controllers`.

## [1.5.0] - 2026-10-29

ManualKit: provider timeouts + PSR-3 logging, strict config validation, scoped asset package, standalone lightbox build See [UPGRADING](UPGRADING.md#to-150).

### Added

- `machine_translation.timeout` (30 s idle) and `machine_translation.max_duration` (120 s total) on every DeepL /
  LibreTranslate request; a stalled provider now fails the chapter with `… request failed: …` (REQ-RUNTIME-001).
- Provider requests log start / success / failure (`info` / `error`) on the application logger, without the key or
  the texts; logging policy in [SECURITY](SECURITY.md#logging) (REQ-OBS-001).
- Asset package `nowo_manual_kit` (`/bundles/nowomanualkit`) registered from the extension's `prepend()`; the default
  template links `asset('css/manual.css', 'nowo_manual_kit')`; Twig `nowo_manual_asset_package()` (REQ-ASSETS-004).
- Self-contained lightbox `js/manual-lightbox.js` (Vite IIFE of Stimulus plus the controller, sources in
  `src/Resources/assets/src`, `make assets` / `pnpm run build`; CI checks the committed build is current) and
  `standalone_lightbox: true` to load it from the default template (REQ-ASSETS-001).
- Cursor pack: `.cursor/mcp.json` (Engram), `.cursor/rules/*.mdc` and the Spec Kit skills `.cursor/skills/speckit-*`
  are now versioned (REQ-IDE-001 / REQ-IDE-003 / REQ-SPECKIT-001).

### Changed

- **Strict configuration (REQ-SF-006):** empty `directory` / `template` / `layout` / `cache`, malformed locales,
  non-`http(s)` `docs_url` / provider `url`, `deepl` without `api_key` and `libretranslate` without `url` fail the
  container compile with the path and the allowed values. See [UPGRADING](UPGRADING.md#unreleased).
- `nowo_manual_asset()` resolves through the asset package instead of a hard-coded `/bundles/nowomanualkit/` prefix.
- `symfony/asset` and `psr/log` are now explicit dependencies.
- Spec Kit baseline: the code inventory is grouped by domain with a coverage summary (REQ-SPECKIT-003).

## [1.4.0] - 2026-10-28

Security: unknown chapter audience fails closed; admin_role cannot be empty. See [UPGRADING](UPGRADING.md#to-140).

### Security

- **Unknown chapter audience fails closed.** A manifest `audience` other than `member` / `admin` (a typo such as
  `admins`) made the chapter visible to members; it is now admin-only and reported in `problems()` (like audience
  blocks, which already failed closed).
- **`admin_role` cannot be empty.** `''` would have opened admin chapters, blocks and images to everybody; the
  configuration now rejects it.

### Changed

- **Developer tooling (REQ-CS-001):** `make validate-phpdoc` is read-only and now part of `make release-check`: it fails when a class or public method in `src/` has no PHPDoc block (the former `@return` check asked for tags that `cs-fix` (`no_superfluous_phpdoc_tags`) removes; `make fix-phpdoc` is gone). Added the 34 missing docblocks.

## [1.3.0] - 2026-10-23

### Added

- Manifest `include`: a glob (`../adr/*.md`) or a folder (`../ops/`) of the docs root, one chapter per Markdown file
  (slug from the file name, title from its `# Heading`, the row's group / audience / icon / tags / toc_depth for all).
- `nowo:manual:check --sources`: fails when a manifest source is missing (container start, deploy); `--strict` fails
  on manifest problems too.

### Changed

- **A manifest entry that cannot be served no longer fails the page.** A missing file, a path outside the docs root,
  a pattern that matches nothing, a bad or repeated slug, a missing or broken manifest: the chapter is left out and
  `ManualCatalog::problems()` lists why (`nowo:manual:check` prints them). In Symfony Beacon v1.97.0 a manual file the
  production image did not ship made every signed-in page answer 500.

## [1.2.0] - 2026-10-23

### Added

- **External chapters**: a manifest row with `file` (e.g. `../CHANGELOG.md`) serves another Markdown file of the docs
  root as a source-only chapter — links resolved from its own folder, never translated, skipped by the check / stamp /
  translate commands. New manifest key `toc_depth` (2–4) limits "On this page". See [USAGE](USAGE.md#external-chapters).
- `specs/001-baseline` (REQ-SPECKIT-001) with a code inventory.

### Fixed

- PHP 8.5: `getimagesize()` reads SVG files, so vector images got a fixed width / height; SVGs keep no intrinsic size
  (the CI cells on PHP 8.5 failed).

## [1.1.0] - 2026-10-23

### Added

- `nowo:manual:translate <locale>` (`--chapter`, `--force`, `--dry-run`): machine-translates the missing and outdated
  chapters with DeepL (API Free or Pro) or a self-hosted LibreTranslate, then stamps them. Only prose is sent; code,
  anchors, comments, link targets and HTML are kept, relative links get `../`, bold UI labels take the application's
  own translations, and a reviewed file (without `<!-- machine-translated -->`) is never overwritten without
  `--force`. Configuration `nowo_manual_kit.machine_translation` (off by default). See
  [USAGE](USAGE.md#machine-translation).

## [1.0.1] - 2026-10-23

### Fixed

- Docs: import the routes with `trailing_slash_on_root: false`, so the manual's home is `/manual` and not `/manual/`
  (README, INSTALLATION, `Resources/config/routes.php`). Found while moving Symfony Beacon onto the bundle.

## [1.0.0] - 2026-10-23

First release: the in-app manual of Symfony Beacon, extracted into a bundle and made translatable. See
[UPGRADING](UPGRADING.md#100-2026-10-23).

### Added

- `ManualCatalog`: chapters of `{directory}/manifest.yaml` in order (slug, group, audience, icon, tags), titles from the
  first `# ` line, neighbours among the readable chapters; a broken manifest throws.
- Translations per locale in `{directory}/{locale}/{slug}.md`, with `<!-- translation-of: <hash> -->` and the states
  `source`, `translated`, `outdated`, `missing`; untranslated chapters fall back to the source with a notice.
- `ManualRenderer`: CommonMark + GFM with GitHub heading ids and permalinks, stable anchors (`<a id>` before or inside a
  heading), chapter links → routes (also `../x.md` from translation folders), other docs → `docs_url`, audience blocks
  `admin` / `github` that fail closed, HtmlSanitizer, figures (caption, intrinsic size, portrait class, galleries),
  CommonMark attributes, table of contents with `<!-- tags: … -->`, cache per chapter / locale / audience / version.
- `ManualController`: `nowo_manual_index`, `nowo_manual_chapter`, `nowo_manual_chapter_md` (301), `nowo_manual_image`
  (sandboxing CSP, `nosniff`); `role` / `admin_role` with 404 for admin chapters.
- Twig: `manual_href()`, `manual_is_external()`; default `chapter.html.twig` and `layout.html.twig` (configurable
  `template` and `layout`), `manual.css` with `--nowo-manual-*` custom properties.
- Stimulus peer `manual_lightbox_controller.ts` (figure lightbox with previous / next, keyboard, captions).
- Commands `nowo:manual:check [--strict]` and `nowo:manual:stamp <locale> <chapter>`.
- `ManualSearchProvider` for `nowo-tech/search-kit-bundle` (registered only when it is installed).
- Translations in 7 locales (en, es, de, fr, it, nl, pt), domain `NowoManualKitBundle`.
- Symfony 8.1 FrankenPHP demo with an English / Spanish sample manual.
