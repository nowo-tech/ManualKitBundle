# Upgrading

This guide lists the changes integrators must apply when upgrading between versions.

## Table of contents

- [Unreleased](#unreleased)
- [To 1.20.0](#to-1200)
- [To 1.19.0](#to-1190)
- [To 1.18.0](#to-1180)
- [To 1.17.0](#to-1170)
- [To 1.16.0](#to-1160)
- [To 1.15.0](#to-1150)
- [To 1.14.1](#to-1141)
- [To 1.14.0](#to-1140)
- [To 1.13.0](#to-1130)
- [To 1.12.1](#to-1121)
- [To 1.12.0](#to-1120)
- [To 1.11.0](#to-1110)
- [To 1.10.0](#to-1100)
- [To 1.9.0](#to-190)
- [To 1.8.0](#to-180)
- [To 1.7.0](#to-170)
- [To 1.6.0](#to-160)
- [To 1.5.1](#to-151)
- [To 1.5.0](#to-150)
- [To 1.4.0](#to-140)
- [1.3.0 (2026-10-23)](#130-2026-10-23)
- [1.2.0 (2026-10-23)](#120-2026-10-23)
- [1.1.0 (2026-10-23)](#110-2026-10-23)
- [1.0.1 (2026-10-23)](#101-2026-10-23)
- [1.0.0 (2026-10-23)](#100-2026-10-23)
  - [From an application-local manual](#from-an-application-local-manual)

## Unreleased

## To 1.20.0

From **1.19.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

From **1.19.x**:

```bash
composer update nowo-tech/manual-kit-bundle
```

Nothing is required: without a link context the links, the HTML and the rendering cache keys are those of 1.19, so the
cached chapters stay valid.

- **Serving the manual under several section prefixes** — import the routes again under each prefix, with its own name
  prefix and a `_manual_link_context` default ([CONFIGURATION](CONFIGURATION.md#link-context),
  [USAGE](USAGE.md#section-prefixes-link-context)). Each section then gets its own links and its own cache entries.
- **A renderer of your own** (`ManualRendererInterface` alias) keeps working on pages without a link context. On a page
  with one, it must implement `LinkContextAwareManualRendererInterface` (`renderInContext()`), or the page fails with a
  `LogicException` instead of being served with another section's links.
- **Authorize each section before the manual controller runs** (403 / 404 for an organization the user is not in): the
  bundle does not check the section or tenant segment, and every distinct prefix value adds cache entries (kept an
  hour, `ManualRenderer::CONTEXT_TTL`). Give every `{placeholder}` a requirement at least as strict as
  `ManualLinkContext::PATTERN`; a value that still makes no safe prefix answers 404 on
  the manual's routes, and host templates get the links without a prefix.
- **Your own `ManualLinkContextResolverInterface`** is optional. If the prefix holds a tenant or organization segment,
  build it from the request (never from a value kept in the service), so two tenants never share a rendering.
- **Templates** that call `manual_chapter_path()`, `manual_index_path()` or `manual_href()` get the prefix of the page
  (its `manual_link_context` variable) or of the request. Links printed with `path('nowo_manual_…')` do not: switch
  them to these functions.

## To 1.19.0

From **1.18.x**:

```bash
composer update nowo-tech/manual-kit-bundle
```

Nothing is required. The catalog now keeps its read of `manifest.yaml` and checks the files it read on every call, so
an edited manifest, chapter or translation is still served at once, also by a worker that is never reset.

- **`nowo:manual:redirects --strict` is much faster**: it reads each locale once per run instead of once per link.
  Nothing to change in CI.
- **`ManualCatalog` is no longer a `readonly` class** (it stays `final`; its constructor properties are still
  `readonly`). It implements `Symfony\Contracts\Service\ResetInterface` and is tagged `kernel.reset` by
  autoconfiguration. Code that only uses `ManualCatalogInterface` sees no change.
- **A catalog of your own** keeps working. Implement `MultiLocaleManualCatalogInterface` too and the redirects command
  reads it once for all locales; without it the command calls `all()` once per locale (no longer `find()` per link).
- **The redirects command now looks link targets up in `all()` (or `allIn()`) keyed by slug, not with `find()`.** With a
  catalog of your own, a chapter that `find()` returns but `all()` leaves out is now reported as "not a chapter", and
  of two chapters with the same slug the last one listed is the one checked.
- **Freshness** — a file whose modification or change time is in the last two seconds is read again on every call
  until it settles, so a copy that keeps an old modification time (`cp -p`, `rsync -t --inplace`, `tar x`) is seen
  too (its change time is new). A file whose modification time is in the future (a clock skew between the build and
  the server) stays "recent" until that time passes: the catalog reads it on every call (correct, only slower). Fix
  the times (`touch`) if `find()` stays slow after a deploy.
- **`include` with a wildcard folder** (`../docs/*/*.md`): the folder above the wildcard and every folder it expands
  to are checked, so a folder or a file added at either level is seen.

## To 1.18.0

From **1.17.x**:

```bash
composer update nowo-tech/manual-kit-bundle
```

Nothing is required: `search.fallback_locales` defaults to `[]`, so the search reads the request locale only, as before.

- **Optional: search other locales too.** List them in order; each must be `source_locale` or a configured locale
  (`locales`, else `kernel.enabled_locales`), once. A misspelt or unconfigured locale now stops the container build.
  ```yaml
  nowo_manual_kit:
      search:
          fallback_locales: [en]
  ```
  Hits found only in a fallback locale come after the request-locale ones, one per chapter and section.
  `ManualSearchHit` gains `locale` and `fallback` (new optional constructor arguments, so code that builds hits keeps
  working); the SearchKit group shows an `EN` badge on fallback rows. Mark them in a search page of your own with
  `hit.fallback` / `hit.locale`.
- **A retriever of your own** (for example behind an "ask the manual" assistant) can inject
  `Nowo\ManualKitBundle\Search\ManualSearchChapters` and loop over `readable($reader, $locale)` instead of filtering
  `ManualCatalogInterface::all()` itself. It then follows `search.fallback_locales` and the same access rules as the
  search ([USAGE](USAGE.md#search)).
- **A catalog of your own** keeps working; it is read once per searched locale. Implement
  `Nowo\ManualKitBundle\Catalog\MultiLocaleManualCatalogInterface::allIn()` to read all locales at once (for example
  one `WHERE locale IN (…)` query).
- **Localized images (ZMX-I2).** A file in `images/<locale>/` that is a symbolic link to another file of `images/` is no
  longer served under the locale URL: copy the file into the locale folder, or delete the link so the chapter shows the
  shared image.

## To 1.17.0

From **1.16.x**:

```bash
composer update nowo-tech/manual-kit-bundle
```

Nothing is required. Without an `images/<locale>/` folder every chapter renders and serves its images as before. To
localize screenshots, put the translated copy of `images/x.webp` at `images/<locale>/x.webp`
([CONFIGURATION](CONFIGURATION.md#localized-images)); the new route `nowo_manual_image_locale` ships with the existing
route import, so no routing change is needed.

## To 1.16.0

From **1.15.x**:

```bash
composer update nowo-tech/manual-kit-bundle
```

No change is required: without the opt-in the machine translation settings still come from
`nowo_manual_kit.machine_translation` (`%env()%`), now read through `ManualKitConfigProviderInterface` on each request.

- **Fail closed at runtime.** A DeepL key or LibreTranslate URL that is empty when the command runs (for example an
  unset `DEEPL_API_KEY`), a key with spaces or control characters, a URL with credentials (`https://user:pass@…`) or a
  non-`http(s)` URL now stops `nowo:manual:translate` with `InvalidManualKitConfigException` before any request.
  Timeouts above 600 s and deadlines above 3600 s are clamped.
- **Optional: settings in the database.** Install `nowo-tech/instance-settings-bundle` ^1.25 and set
  ```yaml
  nowo_manual_kit:
      settings:
          instance_settings: true
  ```
  The `manual_kit` section (API key as an encrypted secret, URL, timeouts, formality) then wins over the configuration;
  `php bin/console nowo:instance-settings:seed-from-fallbacks` copies the current configuration into it. With the
  opt-in, `api_key` / `url` may be left out of the configuration.
- **Stored endpoints are guarded (env-only).** A URL that does not come from `machine_translation.url` (stored in
  Instance Settings, or returned by your provider) must be `https://api.deepl.com` / `https://api-free.deepl.com` for
  DeepL, or a host listed in the new env-only `machine_translation.allowed_hosts` for LibreTranslate (https only unless
  `machine_translation.allow_http: true`), and must not resolve to a private, loopback, link-local or reserved
  address. Keep an internal LibreTranslate (`http://libretranslate:5000`) in the configuration / `.env`: the configured
  URL is not restricted. Provider requests no longer follow redirects.
  ```yaml
  nowo_manual_kit:
      machine_translation:
          allowed_hosts: [libretranslate.example.com]   # LibreTranslate hosts a stored URL may name
          allow_http: false
  ```
- **Optional: your own source.** Alias `Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface` to your service
  (it must be stateless or reset per request in FrankenPHP worker mode). The bundle still validates every value.
- Code that built `DeepLTranslator` / `LibreTranslateTranslator` directly keeps working; the new last argument
  `$config` takes a provider. Reflection on their former `timeout` / `maxDuration` / `apiKey` / `url` / `formality`
  properties no longer works (they are read from the provider).
- A test asserting the build error of `deepl` without `api_key` (or `libretranslate` without `url`) should match the
  message, not the path: the path is now `nowo_manual_kit`.

## To 1.15.0

From **1.14.x**:

```bash
composer update nowo-tech/manual-kit-bundle
```

- **SearchKit 1.8 or later.** 1.15.0 conflicts with `nowo-tech/search-kit-bundle` `<1.8` (it reads
  `SearchQuery::terms()`). With an older SearchKit, Composer keeps ManualKit 1.14; update SearchKit first.
- **Header search:** nothing to do. With `nowo_search_kit.synonyms.enabled: true` the "Manual" group matches synonyms
  too (the built-in concept groups with `synonyms.builtin_dictionary`, plus your `SearchSynonymProviderInterface`
  services). With synonyms off it matches the typed text only, as before.
- **Your own manual search box:** inject `Nowo\ManualKitBundle\Search\ManualSearch` and call
  `search($text, $limit)`; it returns a `ManualSearchResult` (`hits`: `title`, `url`, `subtitle`, `icon`, `section`;
  `total`) or null, for the reader of the current request. It works without SearchKit. Synonyms come from
  `ManualSynonymsInterface`: SearchKit's when it is registered with synonyms on, or alias the interface to your own
  service (`App\Search\ManualSynonyms` implementing `alternatives(string $text, ?string $locale): list<string>`):

  ```yaml
  services:
      Nowo\ManualKitBundle\Search\ManualSynonymsInterface: '@App\Search\ManualSynonyms'
  ```

  If you called `ManualSearchProvider::search(new SearchQuery(...))` directly for such a box, switch to
  `ManualSearch::search()`: a hand-built `SearchQuery` carries no synonym terms.
- The host application (spec 240 FR-037b): keep the header search on SearchKit's synonyms (Q4-1: built-in dictionary + the host application
  product terms); a host application manual search box gets the same synonyms through `ManualSearch` with no extra wiring.

## To 1.14.1

From **1.14.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

## To 1.14.0

From **1.13.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

## To 1.13.0

From **1.12.1**:

```bash
composer update nowo-tech/manual-kit-bundle
```

Named audiences and manual roots (1.13, see [CONFIGURATION — audiences](CONFIGURATION.md#audiences)). Nothing to do for
a manual that only uses `member` / `admin`; check these points:

- **Unknown audiences stop the build.** A manifest `audience` other than `member` / `admin` / a configured audience (a
  typo such as `admins`), or a block marker naming one (`<!-- audience: admins -->`), used to be treated as admin-only
  or dropped; it now fails the container build (or `cache:warmup` when `directory` comes from an env var). Fix the name
  or add it to `nowo_manual_kit.audiences`. `<!-- audience: github -->` stays allowed.
- **`admin_role` and `audiences.admin` are one setting.** Keep `admin_role`, or move it to `audiences.admin`; setting
  both to different values fails the build.
- **`<!-- audience: member -->` blocks** are now shown to every reader of the default root (they were dropped for
  everyone).
- **Your own `ManualRendererInterface`** keeps working in the default root: it is called with `render($chapter, $admin)`
  and never receives named audiences. To render named-audience blocks, implement
  `ReaderAwareManualRendererInterface::renderFor()`. With `roots` configured it **must** implement it: the container
  build fails otherwise (a 1.12 renderer would render another root's pages with the default root's blocks and links).
- **Your own `ManualAccessInterface`** keeps deciding who reads the default root (`canRead()`) and who holds `admin`
  (`isAdmin()`); named audiences go through `ManualReaderResolverInterface` (alias it to replace them).
  `ManualAccess::canReadChapter()` applies the admin-only rule only to chapters that use `member` / `admin` alone.
- **Your own chapter template**: link the index with `manual_index_path()` instead of `path('nowo_manual_index')` if
  the template serves a second root; `manual_chapter_path()` already follows the page's root.
- **`ManualCatalog::visible()` / `neighbours()` / `children()`** still take `bool $admin` and only know the 1.12 rule
  (`$admin = true` returns every chapter, named audiences included). Filter with `ManualAudiences::canSee()` and a
  `ManualReader` instead.
- **A second root**: add it under `nowo_manual_kit.roots` with its `firewalls` (required), optionally pin the default
  root with `default_firewalls`, and import its routes with `type: nowo_manual`
  ([CONFIGURATION — roots](CONFIGURATION.md#roots)).
- **Stray markers**: only a reader who holds every configured audience keeps the text after an unclosed or misspelt
  audience marker (an administrator, with the 1.12 configuration); everyone else gets the chapter cut there. The text
  after a stray `<!-- audience: github -->` opening is dropped for everyone.

## To 1.12.1

From **1.12.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

To 1.12.1: a file in `images/` that is a symbolic link pointing outside the folder now returns 404 for every reader, administrators included (symlinking `images/` itself still works).

## To 1.12.0

From **1.11.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

Additive; nothing changes until you enable it.

- New optional key `nowo_manual_kit.device_views` (`enabled: false`, `breakpoint: 768`, `image_suffix: '.phone'`).
  Disabled, every page, search hit and image renders exactly as in 1.11.0 (pinned by `DeviceViewsBcTest`).
- To use it: set `device_views.enabled: true`, run `assets:install` (or your deploy's equivalent) so
  `public/bundles/nowomanualkit/js/manual-devices.js` exists, and write `<!-- device: phone -->` …
  `<!-- /device -->` / `<!-- device: desktop -->` … `<!-- /device -->` blocks where the phone differs
  ([USAGE](USAGE.md#desktop-and-phone-views)). Add phone screenshots as `images/x.phone.webp` next to `images/x.webp`.
- **Existing `<!-- device: … -->` comments** in your chapters (unlikely) become device blocks once enabled.
- A custom chapter template that does not extend the bundle's page receives a new `device_views` variable (null unless
  enabled and the chapter has device content); print the switch as shown in [TEMPLATES](TEMPLATES.md#variables).
  `RenderedManualChapter::$toc` entries may carry a `device` key, and `RenderedManualChapter` has a new
  `deviceViews` flag (constructor argument with a default).
- `ManualRenderer` and `ManualController` take a new last constructor argument (`DeviceViews $devices`, default
  disabled); `ManualRoutes::generate()` an optional `$query`. Only code that instantiates them itself is concerned.
- The renderer cache version is bumped: chapters are rendered again once after the upgrade.

## To 1.11.0

From **1.10.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

Target **1.11.0**. Additive; deploy steps below.

- New optional key `nowo_manual_kit.redirects` and manifest entry `redirects:` (a YAML file of the manual directory or
  an inline mapping): chapters and anchors that moved ([CONFIGURATION](CONFIGURATION.md#redirects)). An existing
  manifest gains nothing unless it adds `redirects:`.
- **The map is read when the container is built**, including the manifest's `redirects:` file. In production, an edit
  to the map needs a cache clear (`cache:clear` / `cache:warmup`) or a redeploy. A debug container rebuilds by itself
  because it tracks the files. An absolute URL, `//`, a scheme or a cycle stops the build.
- **The docs directory must be present where the container is built.** A build stage without the manual directory
  (for example a Docker stage that copies `docs/` later), or a `directory` built from an env var, falls back to the
  inline `nowo_manual_kit.redirects` map only, silently. Build the container where `docs/manual` exists, or keep the
  map inline.
- Run `assets:install` (or your deploy's equivalent) so `public/bundles/nowomanualkit/js/manual-anchors.js` exists. The
  default chapter template loads it only on pages whose anchor map is not empty.
- A custom chapter template (`nowo_manual_kit.template` or an override of `chapter.html.twig`) that does not extend the
  bundle's page receives a new `anchor_redirects` variable. Print it as shown in [TEMPLATES](TEMPLATES.md#variables)
  to keep the client-side anchor redirects. Server redirects work without it.
- Every 301 the bundle answers now has `Cache-Control: private, no-cache`. A proxy that cached the old `.md` or
  nested-chapter 301s stops doing so.
- The renderer cache version is bumped: chapters are rendered again once after the upgrade.
- `ManualController` takes a new last constructor argument (`ChapterRedirectsInterface $redirects`, default an empty
  map). Only code that instantiates the controller itself is concerned.
- CI: add `php bin/console nowo:manual:redirects --strict` next to `nowo:manual:check --strict`. It also checks the
  links written inside the chapters (old slugs, missing chapters, missing anchors).

## To 1.10.0

From **1.9.0**: additive, no action needed.

```bash
composer update nowo-tech/manual-kit-bundle
```

`ManualCatalog` and `ManualRenderer` now implement `ManualCatalogInterface` and `ManualRendererInterface`, aliased to the bundle services; the bundle's own services type-hint the interfaces. Type-hint the interfaces in new code (the class ids keep working). To replace one, alias the interface to your own service; a replacement renderer must keep the audience rule (members never receive admin content) and sanitise its HTML.

## To 1.9.0

From **1.8.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

No breaking change; with the default configuration the pages, navigation and search are the same.

- `ManualController` and `ManualSearchProvider` now take `ManualAccessInterface` instead of the `ManualAccess` class
  (`ManualAccess` implements it, so code that builds them by hand keeps working). `ManualAccess` takes an optional 4th
  argument, the `ManualChapterAccessCheckerInterface`.
- Optional, per-chapter rule:

  ```yaml
  services:
      Nowo\ManualKitBundle\Security\ManualChapterAccessCheckerInterface: '@App\Help\PlanChapterAccess'
  ```

  Links to a refused chapter inside another chapter's text stay links (the rendered chapters are cached per
  audience, not per user); they lead to a 404.
  With such a rule active, images are only served when they appear in a chapter the viewer may open (administrators
  included); an image that no readable chapter shows becomes a 404. Without a host rule, images behave as in 1.8.
- A replaced `ManualAccessInterface` cannot open `audience: admin` chapters to non-admins: the bundle checks
  `adminOnly` against `isAdmin()` itself before `canReadChapter()`.
- Optional, own machine translator:

  ```yaml
  nowo_manual_kit:
      machine_translation:
          provider: service
          service: App\Infrastructure\Translation\GatewayMachineTranslator
  ```

## To 1.8.0

From **1.7.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

No action required: with `groups: []` (default) and no block filled, the chapter page renders byte for byte as in 1.7.

An application with its own chapter page (`nowo_manual_kit.template`) can now extend the bundle's instead of copying it:

1. Move the group order and labels to config:

   ```yaml
   nowo_manual_kit:
       groups:
           - { key: using, label: manual.group.using }
           - { key: project, label: manual.group.project }
   ```

2. Make the template extend `@NowoManualKitBundle/chapter.html.twig`, import `@NowoManualKitBundle/_macros.html.twig`
   when it needs the sub-page tree, and keep only the blocks it changes (`manual_nav`, `manual_nav_start`,
   `manual_body`, `manual_body_start`, `manual_aside`). See [TEMPLATES — Blocks](TEMPLATES.md#blocks).

## To 1.7.0

From **1.6.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

The close now waits for its fade: the `hidden` state, `dialog.close()` or removal comes up to 150 ms later than before, and a test should wait for the closed state or set the durations to `0ms`. With no transition (`0ms`, or a page without the bundle's CSS) it all happens at once, as before. Durations come from UiKit's `--nowo-ui-motion-*` tokens with fallbacks here, so no UiKit release is needed.

## To 1.6.0

From **1.5.1**:

```bash
composer update nowo-tech/manual-kit-bundle
```

No action needed: a manifest without `parent` renders byte for byte as in 1.5.1 (BC test), and every route name and URL
is unchanged. To use sub-pages (see [USAGE](USAGE.md#sub-pages)):

- Add `parent: <slug>` to the child rows of `manifest.yaml`; move their files to `docs/manual/<parent>/<slug>.md` if
  you like (translations to `docs/manual/<locale>/<parent>/<slug>.md`).
- **Own chapter template?** Link chapters with `manual_chapter_path(item)` instead of
  `path('nowo_manual_chapter', {chapter: item.slug})` — the old form still works for nested chapters through a 301 —
  and use the new `ancestors` / `children` variables for a breadcrumb and a sub-page list (the default template shows
  how; `nowo_manual_breadcrumbs_template()` gives UiKit's breadcrumb partial when installed). `chapters` now also
  holds nested chapters, each right after its parent; filter `c.ancestors is empty` for the top level.
- BreadcrumbKit trails keyed on `nowo_manual_chapter` do not cover `nowo_manual_child` / `nowo_manual_grandchild`.

## To 1.5.1

From **1.5.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

From **1.5.0**: no action needed if you import `@NowoManualKitBundle/Resources/config/routes.php` (see [INSTALLATION](INSTALLATION.md)). If the manual was reachable in your app only through the default `routing.controllers` import (Symfony >= 7.3), import `routes.php` explicitly with a prefix.

## To 1.5.0

From **1.4.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

```bash
composer update nowo-tech/manual-kit-bundle
php bin/console assets:install public   # new file: js/manual-lightbox.js
```

- **Published assets go through the `nowo_manual_kit` asset package.** The bundle now registers
  `framework.assets.packages.nowo_manual_kit` (`base_path: /bundles/nowomanualkit`). If an overridden template links
  `/bundles/nowomanualkit/css/manual.css` by hand, replace it with `{{ asset('css/manual.css', 'nowo_manual_kit') }}`
  (or keep `nowo_manual_asset('css/manual.css')`, which now resolves through the package). Remove any copy of the
  package from your `framework.assets.packages`. `symfony/asset` is now a dependency and `framework.assets` must stay
  enabled.
- **Stricter configuration.** Values that used to be accepted silently now fail the container compile with the path:
  empty `directory`, `template`, `layout` or `cache`; a `source_locale` / `locales` entry that is not a locale; a
  `docs_url` or `machine_translation.url` that is not an absolute `http(s)` URL; `provider: deepl` without `api_key`;
  `provider: libretranslate` without `url`. Fix the YAML the message points at.
- **Provider timeouts.** Machine-translation requests now stop after `machine_translation.timeout` (30 s idle) /
  `max_duration` (120 s total). Raise them for very large chapters on a slow provider.
- `ManualLinkExtension`'s last constructor argument (`string $assetsBase`) is replaced by `?Packages $packages` and
  `bool $standaloneLightbox`; only code that builds the extension by hand is affected.

## To 1.4.0

From **1.3.0**:

```bash
composer update nowo-tech/manual-kit-bundle
```

## 1.3.0 (2026-10-23)

- A manifest problem no longer throws a `RuntimeException`: the chapter is left out and `ManualCatalog::problems()` /
  `nowo:manual:check` report it. Code that caught the exception should read `problems()` instead.
- Add `php bin/console nowo:manual:check --sources` to your CI and to the container start, so a missing source shows
  up before your users miss a chapter.

## 1.2.0 (2026-10-23)

No change needed. To serve another Markdown file of your docs (e.g. the CHANGELOG), add a manifest row with `file`
(USAGE, *External chapters*).

## 1.1.0 (2026-10-23)

No change needed. To use `nowo:manual:translate`, install `symfony/http-client` and set
`nowo_manual_kit.machine_translation.provider` (see CONFIGURATION).

## 1.0.1 (2026-10-23)

No code change. If you import the routes with a prefix, add `trailing_slash_on_root: false` to the import so the
home is served at `/manual` rather than `/manual/` (see INSTALLATION).

## 1.0.0 (2026-10-23)

First release — nothing to upgrade. Install it with [INSTALLATION.md](INSTALLATION.md).

### From an application-local manual

Applications that served `docs/manual` with their own controller (the host application layout the bundle comes from) move
to the bundle like this:

1. Remove the local catalog, renderer, controller, Twig link extension and search provider; register the bundle and
   import its routes with the old prefix (`/manual`, or `/{_locale}/manual`).
2. Rename the routes everywhere (templates, `path()`, menus, SearchKit quick actions, tests):

   | Before (typical) | 1.0.0 |
   | --- | --- |
   | `manual_index` | `nowo_manual_index` |
   | `manual_chapter` | `nowo_manual_chapter` |
   | `manual_chapter_md` | `nowo_manual_chapter_md` |
   | `manual_image` | `nowo_manual_image` |

3. Keep your page: set `template` to your existing chapter template — it receives the same `rendered`, `chapters`,
   `previous`, `next` variables. Add the translation notice (`rendered.chapter.translation.value` is `missing` or
   `outdated`) if you translate the manual.
4. `manual_href()` / `manual_is_external()` keep their names; configure `docs_url` and `in_app` instead of the local
   parameters.
5. The lightbox: re-export the bundle's peer under the identifier your template uses (`export { default } from
   '…/manual-kit-bundle/src/Resources/assets/stimulus-peers/manual_lightbox_controller';`).
6. Before translating, add stable anchors (`<a id="…"></a>`) to the sections the application links to, so the links
   survive translated headings.
