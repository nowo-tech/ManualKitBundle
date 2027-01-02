# Usage

## Table of contents

- [The manual folder](#the-manual-folder)
- [manifest.yaml](#manifestyaml)
- [Chapters](#chapters)
- [Links](#links)
- [Stable anchors](#stable-anchors)
- [Sub-pages](#sub-pages)
- [Chapter redirects](#chapter-redirects)
- [External chapters](#external-chapters)
- [Audiences](#audiences)
  - [Named audiences](#named-audiences)
  - [A second manual root](#a-second-manual-root)
- [Desktop and phone views](#desktop-and-phone-views)
- [Figures](#figures)
- [Translations](#translations)
- [Checking translations](#checking-translations)
- [Machine translation](#machine-translation)
  - [Key, URL and timeouts from the database or your own store](#key-url-and-timeouts-from-the-database-or-your-own-store)
- [Linking from the application](#linking-from-the-application)
- [Section prefixes (link context)](#section-prefixes-link-context)
- [Templates](#templates)
- [Styling](#styling)
- [Lightbox](#lightbox)
- [Search](#search)
- [Services for your own code](#services-for-your-own-code)
- [Using it from a DDD / hexagonal application](#using-it-from-a-ddd--hexagonal-application)
- [Browser console](#browser-console)

## The manual folder

```text
docs/manual/                 # nowo_manual_kit.directory
├── manifest.yaml            # the chapters, in reading order
├── README.md                # the home page (slug README, route nowo_manual_index)
├── 01-getting-started.md
├── 02-dashboard.md
├── 05-administration.md
├── images/                  # shared by every language
│   └── dashboard.webp
└── es/                      # one folder per translation locale
    ├── README.md
    └── 02-dashboard.md
```

The root files are the manual's source language (`source_locale`). The same folder is a valid GitHub manual: every link
and image below resolves on GitHub too.

## manifest.yaml

```yaml
chapters:
  - { slug: README, icon: 'tabler:home' }
  - { slug: 01-getting-started, group: using, tags: [start, onboarding, empezar] }
  - { slug: 02-dashboard, group: using, icon: 'tabler:layout-dashboard' }
  - { slug: 05-administration, group: administration, audience: admin, tags: [users, roles] }
```

| Key | Default | Meaning |
| --- | --- | --- |
| `slug` | — (required) | File name without `.md`; letters, digits and dashes only. `README` is the home page. |
| `group` | `using` | Sidebar group; its label is the translation `group.<key>` (domain `NowoManualKitBundle`). The bundle ships `using`, `project` and `administration`; add your own keys in `translations/NowoManualKitBundle.<locale>.yaml`. |
| `audience` | `member` (1.13: [`default_audience`](CONFIGURATION.md#default_audience)) | Who may read the chapter: `admin` (only `admin_role`), or 1.13 any configured audience, one or several: `audience: developer`, `audience: 'admin, developer'`, `audience: [user, customer]` — see [Audiences](#audiences). |
| `icon` | `tabler:book` | Icon name for custom templates (the default template renders none). |
| `tags` | `[]` | Search keywords and synonyms, in any language. |
| `file` | — | 1.2: serve another Markdown file of the docs root instead of `{slug}.md`, e.g. `../CHANGELOG.md` — see [External chapters](#external-chapters). |
| `include` | — | 1.3: a glob (`../adr/*.md`) or a folder (`../ops/`) of the docs root: one chapter per Markdown file, slug from the file name, the row's other keys for all of them (no `slug`). |
| `toc_depth` | `4` | 1.2: deepest heading level listed in "On this page" (2–4), e.g. `2` for a long CHANGELOG. |
| `parent` | — | 1.6: the slug of the chapter this one sits under — see [Sub-pages](#sub-pages). |

A slug that is not `[A-Za-z0-9-]+`, or a listed chapter without its file, throws when the manifest is read — a broken
manual fails loudly in tests instead of serving a partial one.

## Chapters

Plain CommonMark + GitHub Flavored Markdown (tables, task lists, strikethrough, autolinks), raw HTML allowed but always
sanitised. The first `# Title` line is the chapter title (in the sidebar, the page `<h1>`, the search) and is removed
from the body. `##` – `####` headings get GitHub's ids and a `#` permalink; `##` and `###` form the "On this page" list.

CommonMark attributes style an image or a link: `![Wide](images/a.webp){.manual-img--small width=320}`.

## Links

| In the Markdown | In the app |
| --- | --- |
| `02-dashboard.md`, `./02-dashboard.md#filters` | The chapter route, fragment kept |
| `README.md` | `nowo_manual_index` |
| A link to an `audience: admin` chapter | The link for administrators; plain text for members |
| `../PRODUCTION.md#tls`, `05-unlisted.md`, `../ops/` | `docs_url` + the path from the docs root, new tab |
| `https://…`, `mailto:…` | Unchanged, `target="_blank" rel="noopener noreferrer"` for http(s) |
| `#section` | Unchanged |

From a translation folder, write the same links with `../` (`../02-dashboard.md#filters`, `../images/a.webp`): they
resolve on GitHub from `es/`, and the app treats them like the source links.

## Stable anchors

GitHub derives a heading id from its text, so a translated heading gets another id and a link from the application to
`#filters` breaks in Spanish. Give the sections you link to an explicit id — on its own line before the heading
(followed by a blank line), or inside it:

```markdown
<a id="filters"></a>

## Filter the list

## Users <a id="users"></a>
```

The heading then carries `id="filters"` in every language, in the app and on GitHub. Keep the same `<a id>` in each
translation; `nowo:manual:check` reports the ones a translation lacks.

## Sub-pages

1.6: `parent` nests a chapter under another one, up to **three levels** (chapter → child → grandchild):

```yaml
chapters:
  - { slug: README }
  - { slug: guide, group: using }
  - { slug: install, parent: guide, tags: [setup] }        # docs/manual/guide/install.md
  - { slug: docker, parent: install, tags: [container] }   # docs/manual/guide/install/docker.md
  - { slug: billing, parent: guide, audience: admin }
```

```text
docs/manual/
├── guide.md
├── guide/
│   ├── install.md
│   ├── install/docker.md
│   └── billing.md
└── es/guide/install.md          # translations mirror the sub-folders
```

- **Files.** A nested chapter's file is `{parent path}/{slug}.md` (`guide/install/docker.md`); when that file does not
  exist, `{slug}.md` at the manual root is used. Translations sit in the same sub-folder under the locale
  (`es/guide/install.md`). Slugs stay unique across the whole manual.
- **URLs.** `/manual/guide`, `/manual/guide/install`, `/manual/guide/install/docker` (routes `nowo_manual_chapter`,
  `nowo_manual_child`, `nowo_manual_grandchild`), plus the `.md` forms that redirect (`/manual/guide/install.md`).
  A nested chapter answers only under its own parents; `/manual/docker` redirects (301) to its place in the tree.
  Anchors are unchanged (`#section`). In templates, link a chapter with `manual_chapter_path(chapter)`.
- **Access.** A child takes its parent's `group` and audience and may only narrow the audience: `audience: member`
  under an admin chapter stays admin-only (1.13: a reader needs one audience of the parent **and** one of the child). A page the viewer cannot open answers 404 and links to it read as plain
  text; a hidden parent hides its whole branch.
- **Navigation.** The chapter list shows children under their parent in a folded `<details>` branch, open along the
  current chapter's branch; previous / next walk the tree depth-first; a parent page lists its sub-pages ("In this
  section"); a nested page shows a breadcrumb *Manual › Parent › Child* — UiKit's `breadcrumbs` partial when UiKit is
  installed (page contract), the same markup from the bundle otherwise.
- **Search.** Sub-pages are indexed with their own `tags` and sections, behind the same access rules, and titled
  "Parent › Child".
- **Links.** Relative links work as on GitHub: `guide/install.md` from the top level, `../guide.md` and
  `install/docker.md` from `guide/install.md`, `../../faq.md` from a grandchild; a bare `child.md` naming another
  chapter also resolves. `nowo:manual:check`, `nowo:manual:stamp` and `nowo:manual:translate` walk the sub-folders.
- **Validation.** An unknown parent, a cycle, a fourth level, a parent under the home page, a parent that is not a slug
  or a nested chapter without a file inside the manual (a symbolic link out of it included) leaves that chapter and its
  branch out; a translation linked out of the manual is ignored (the source is served) and records a problem; `nowo:manual:check --strict` / `--sources` fail on it. A child's own `group` is
  ignored (and reported).

A manifest without `parent` renders exactly as in 1.5.

## Chapter redirects

1.11. When chapters are renamed, split or merged, map the old paths to the new ones
([`redirects`](CONFIGURATION.md#redirects): inline config and / or a `redirects:` file named by `manifest.yaml`):

```yaml
# docs/manual/redirects.yaml — `redirects: redirects.yaml` in manifest.yaml
redirects:
    04-projects-and-issues: projects
    '04-projects-and-issues#filters': 'issues#filters'
    'organization#members': 'organization#users'
```

- `GET /manual/04-projects-and-issues` (and `.md`, the child routes) → **301** `/manual/projects`, in the request
  locale, after the same access check as the target (an unauthorised reader gets the target's 404).
- `/manual/04-projects-and-issues#filters` → 301 `/manual/projects?moved_from=04-projects-and-issues`, then
  `js/manual-anchors.js` (loaded by the default chapter template, external file, CSP-safe) moves the reader to
  `/manual/issues#filters` and drops `moved_from` from the address bar.
- `/manual/organization#members` (the heading was renamed) → the script moves the reader to `#users` because
  `#members` is no longer on the page.

Lint the map in CI:

```bash
php bin/console nowo:manual:redirects            # errors: missing target chapter / anchor, a rule from a chapter that still exists
php bin/console nowo:manual:redirects --strict   # also fail on warnings: chains, rules that never apply, old slugs still linked
php bin/console nowo:manual:redirects --file=docs/manual/redirects.next.yaml   # lint a map before deploying it (cycles, URLs)
php bin/console nowo:manual:redirects --route-links=nowo_ui_kit.route_links --route-links=app.help_links
```

The command also reads every chapter file, the source and each translation, and reports the Markdown links written
in them with their `file:line`. Links inside fenced code blocks and links that leave the manual (other repository
docs, URLs, images) are skipped. The renderer never rewrites these links: fix them in the Markdown.

| Link target | Level |
| --- | --- |
| An old slug or a moved anchor (`04-projects-and-issues.md#filters`, `#members` after a rename) | warning (error with `--strict`), with the target to write |
| A chapter that does not exist (`nope.md`) | error |
| An anchor missing in the target chapter, looked up in the administrators' rendering in the same locale (`faq.md#nowhere`, or a translation without the stable anchor) | error |

```text
  error     manual/es/README.md:4   Links to the anchor "filters", which is not in chapter "01-using" (es).
  warning   manual/faq.md:17        Links to the old "01-install#overview": point it at "setup#overview" directly (no redirect hop).
```

1.19: the command reads the chapters of every locale once per run and looks each link up in that list (no catalog
call per link); the administrators' rendering of a target is made once per run and dropped when the command ends.
Measured with 118 chapters, 7 locales and 4,000 links: the link lookups take about 20 ms (about 28 s in 1.18, where
each one read the manifest again), so the run time is the rendering of the link targets, once per chapter and locale.

`--route-links` (repeatable, default `nowo_ui_kit.route_links`) names container parameters holding link maps; every
`manual/<slug>.md#anchor` string found in them that still points at an old slug or a moved anchor is reported with the
target to write instead (the host links should never need a redirect hop). A missing parameter is skipped. Target
anchors are checked in the administrators' rendering of the source-language chapter; `nowo:manual:check` keeps
checking that translations carry the stable anchors.

## External chapters

A manifest row with `file` serves a Markdown file that lives elsewhere in the docs root (the folder that holds the
manual), such as the project CHANGELOG:

```yaml
chapters:
    - { slug: changelog, file: ../CHANGELOG.md, group: administration, audience: admin, toc_depth: 2 }
```

- The path is relative to the manual folder and must resolve to a `.md` file inside the docs root; anything else stops
  the catalogue with an error.
- Its relative links start from its own folder: in `docs/CHANGELOG.md`, `UPGRADING.md#to-2` opens the published
  `docs/UPGRADING.md` (`docs_url`) and `manual/02-dashboard.md` opens the in-app chapter.
- It is source-only: every locale reads the file as it is, with no "not translated" notice, and `nowo:manual:check`,
  `nowo:manual:stamp` and `nowo:manual:translate` skip it.

`include` (1.3) does the same for every Markdown file of a glob or a folder, in file-name order:

```yaml
    - { include: '../adr/*.md', group: administration, audience: admin }   # docs/adr/0001-use-mysql.md → slug 0001-use-mysql
    - { include: '../ops/' }                                              # every docs/ops/*.md
```

**Nothing the manifest lists can break the site (1.3).** A missing file, a `file` / `include` outside the docs root, a
pattern that matches nothing, a bad or repeated slug: that chapter is left out and the catalogue records a *problem*
(`ManualCatalog::problems()`). `nowo:manual:check` prints them; `--strict` and `--sources` fail on them. Run
`php bin/console nowo:manual:check --sources` where the files must exist — in CI and when the production container
starts — so a file your image does not ship (a `.dockerignore` rule) shows up before users miss the chapter.

## Audiences

```markdown
<!-- audience: admin -->
Only administrators read this paragraph (`admin_role`).
<!-- /audience -->

<!-- audience: github -->
Shown on GitHub only — never in the app (screenshot instructions, demo credentials).
<!-- /audience -->
```

Members never receive an admin block, an admin chapter (404, not 403: the response does not reveal that it exists) or a
link to one. The filter **fails closed**: a marker left without its pair — an unclosed block, a typo such as
`<!-- audience admin -->` — hides the rest of the chapter from members instead of showing them what it was guarding.

### Named audiences

1.13: configure your own audiences ([CONFIGURATION](CONFIGURATION.md#audiences)), for example `user`, `admin`,
`developer` and `customer`, then name them in the manifest and in blocks:

```yaml
# manifest.yaml (default_audience: user)
chapters:
  - { slug: README }                                         # user (the default audience)
  - { slug: api, group: developers, audience: developer }
  - { slug: tokens, group: administration, audience: 'admin, developer' }
  - { slug: contact, audience: [user, customer] }
  - { slug: portal-home, group: portal, audience: customer }
```

```markdown
<!-- audience: developer -->
## API keys
Only developers read this section.
<!-- /audience -->

<!-- audience: admin, developer -->
Administrators and developers read this paragraph.
<!-- /audience -->
```

- A reader sees a chapter or a block when they hold **at least one** of its audiences — checked per request with
  `isGranted()` on the audience's role or attribute.
- A chapter the reader may not see answers 404 (no existence oracle) and is left out of the navigation, previous / next,
  the sub-pages list, search results and the anchor map; links to it read as plain text; its images are only served to
  readers whose chapters show them. A block's headings leave "On this page" and search with the block.
- `member` (every reader) and `admin` are built in; `github` blocks never reach the app.
- An audience the configuration does not define stops the container build (deny by default, loudly). The same
  fail-closed rule as above applies to a malformed marker, and to a block nested in a block of the same kind: only a
  reader who holds every configured audience keeps the text after it (never a reader of a second root), and the
  text after a stray `<!-- audience: github -->` opening is dropped for everyone.
- `ManualChapterAccessCheckerInterface` (your own per-chapter rule) still applies on top of the audiences.

### A second manual root

1.13: a [root](CONFIGURATION.md#roots) serves the chapters of some audiences under its own route import and firewall —
for example a customer portal that serves only `customer` chapters to contacts who are not application users:

```yaml
# config/packages/nowo_manual_kit.yaml
nowo_manual_kit:
    audiences: { user: ROLE_USER, customer: ROLE_CRM_CONTACT }
    default_audience: user
    roots:
        portal: { audiences: [customer], role: ROLE_CRM_CONTACT, home: portal-home, firewalls: [portal] }
    default_firewalls: [main]   # optional: the staff manual only in the main firewall

# config/routes/nowo_manual_kit.yaml
nowo_manual_portal:
    resource: portal
    type: nowo_manual
    prefix: /portal/help
    trailing_slash_on_root: false
```

The portal's index (`/portal/help`) serves `portal-home`; its chapters live at `/portal/help/{chapter}` (routes
`nowo_manual.portal.*`). The default root (`/manual`) never serves a `customer` chapter or block, even to a user who
also holds `ROLE_CRM_CONTACT`, and the portal never serves a `user` chapter or block: links across roots read as plain
text, and each root's search group only holds its own chapters. A chapter whose row names an audience of both roots
(`audience: [user, customer]`) is served in both, with each root's URLs. Mounting a root's routes inside another root's
firewall serves nothing (404).

## Desktop and phone views

1.12, with [`device_views.enabled: true`](CONFIGURATION.md#device_views) (off by default). Write the steps that differ
on a phone in a device block; everything outside the blocks is shared:

```markdown
## Filter the list

The filters are the same everywhere; where they live depends on the screen.

<!-- device: desktop -->
**Desktop:**

The filters sit in a column on the left. Right-click a card for its menu.
<!-- /device -->

<!-- device: phone -->
**Phone:**

Tap **Filters**: a bottom sheet slides up. Long-press a card for its menu.
<!-- /device -->
```

- **Parsing** follows the audience blocks: the device name is a word (any case), a block ends at the first
  `<!-- /device -->` (device blocks do not nest; a device block may hold an audience block and the other way round),
  and markers inside code (a fenced block, a raw `<pre>`, an inline `code` span) stay as written. (The audience
  markers are read anywhere, fences included, and fail closed: a sample of an `admin` block in a fence renders empty for
  members.) Only `desktop` and `phone` are device blocks: any other name
  (`<!-- device: tablet -->`) is rejected — its content is shared and the name never reaches the page. A marker without
  its pair is dropped and the content is shared. A block must wrap whole top-level blocks: a marker needs a blank line before it (and must sit outside any backtick span, or it is shown as written); it counts only alone on
  its line at column 0, so a marker inside a list item, a blockquote or a table cell (or after other text on its line)
  is dropped as a literal comment and its content stays shared, in place; markers left in two different HTML elements
  share their content too.
- **On GitHub** the comments are invisible, so both views show. Start a block with a bold label alone on its line
  (`**Phone:**`) so GitHub readers see which is which; in the app that label gets `.manual-device__label` and is hidden
  once the switch is active.
- **In the app** each block becomes `div.manual-device.manual-device--desktop|phone[data-nowo-manual-device]`, its
  content converted and sanitised like the rest of the chapter. A chapter that has device content shows a
  **Desktop / Phone** switch under its title (none on the others): a labelled group of two buttons with
  `aria-pressed`, operable with the keyboard, labels from the bundle catalogue (`devices.label`, `devices.desktop`,
  `devices.phone`). The first view is the one a search hit asks for, else the reader's last choice (`localStorage`,
  key `nowo-manual-device`; a blocked storage is ignored), else the viewport (phone below
  [`breakpoint`](CONFIGURATION.md#device_views)). Switching needs no reload. "On this page" lists the sections of the
  view shown, and the lightbox walks its images only. The switch is `js/manual-devices.js` (external, deferred, no
  inline script or style: CSP-safe) and the styles use the UiKit tokens (`--nowo-ui-*`) with the manual's own as
  fallbacks. Without JavaScript both views show with their labels.
- **Phone screenshots** without a block: when `images/x.webp` has a companion `images/x.phone.webp`
  ([`image_suffix`](CONFIGURATION.md#device_views)), the figure becomes two — `x.webp` for the desktop view,
  `x.phone.webp` (its own size and orientation) for the phone one. Inside a phone block the companion simply replaces
  the image; inside a desktop block it is not used. The companion is looked up by name in the manual's `images/`
  directory only (never through a symbolic link out of it) and is served by the image route like any image a chapter
  shows.
- **Search** indexes the sections of both views; a hit inside a device block links to `?device=<view>#section`, and the
  page opens that view (`device` is checked against the allow-list on the server and in the script; anything else is
  ignored). Shared sections link as before.
- **Translations** treat device blocks like any other content: `nowo:manual:stamp` hashes the whole file (markers
  included) and `nowo:manual:translate` keeps the markers and translates the blocks' text.

## Figures

An image alone in its paragraph becomes a figure:

```markdown
![The dashboard](images/dashboard.webp "Your projects at a glance")
```

- `src` → the `nowo_manual_image` route (`images/x` or `../images/x`; webp, png, jpg, gif, svg);
- the title becomes the `<figcaption>` (and leaves the `<img>`);
- width and height come from the file, `loading="lazy"`, `decoding="async"`;
- a taller-than-wide image (a phone screenshot) gets `manual-img--portrait` / `manual-figure--portrait`, sized like the
  desktop screenshots instead of filling the column;
- several images in one paragraph become a `.manual-gallery`, side by side;
- the image is wrapped in `a.manual-zoom` (opens the file; the lightbox takes over when it is registered).

An image inside a sentence stays inline. Remote images (`https://…`) stay remote. 1.12: with device views on, an image
with a phone companion (`x.phone.webp`) gets a phone twin ([Desktop and phone views](#desktop-and-phone-views)).

## Translations

1. Copy the source chapter to `{locale}/{slug}.md` and translate it — keep the stable anchors and use `../` links.
2. Record the source it was written from:

```bash
php bin/console nowo:manual:stamp es 02-dashboard
```

This adds (or replaces) `<!-- translation-of: 1a2b3c4d5e6f -->` on top of the translation: the first 12 hex digits of
the SHA-256 of the source file. From then on:

| State | When | What the reader sees |
| --- | --- | --- |
| `translated` | the marker matches the source | the translation |
| `outdated` | the source changed since the stamp (or no / another marker) | the translation and a notice that parts may be out of date |
| `missing` | no `{locale}/{slug}.md` | the source and a notice that the chapter is not translated yet |
| `source` | a source-locale or unlisted locale request | the source, no notice |

Chapter titles, the sidebar and the search follow the translation (1.18: the search can also look in other locales,
see [Search](#search)). Images are shared (`images/`), or localized under `images/<locale>/` (1.17).

## Checking translations

```bash
php bin/console nowo:manual:check            # table: locale, chapter, state, missing anchors
php bin/console nowo:manual:check --strict   # exit 1 on manifest problems, outdated translations or missing anchors (CI)
php bin/console nowo:manual:check --sources  # exit 1 when a manifest source is missing (container start, deploy)
```

Missing translations are listed but never fail the check: a new chapter can ship before its translations.

## Machine translation

`nowo:manual:translate` writes the missing and outdated chapters of a locale with a machine translation service
and stamps them. Configure a provider ([CONFIGURATION](CONFIGURATION.md#machine_translation)):

```yaml
nowo_manual_kit:
    machine_translation:
        provider: deepl                     # or libretranslate (self-hosted, no account)
        api_key: '%env(DEEPL_API_KEY)%'     # a DeepL API Free key ends in :fx
        formality: less                     # informal "tú / du" where the language has it
```

```bash
php bin/console nowo:manual:translate es --dry-run          # what would be sent, in characters
php bin/console nowo:manual:translate es                    # missing + outdated chapters
php bin/console nowo:manual:translate es --chapter=02-dashboard --force
```

1.9: to use your own translation service (an internal gateway, another provider), implement
`Nowo\ManualKitBundle\Translation\MachineTranslatorInterface` and set `provider: service` with
`service: <your service id>` (the container compile fails when that service does not implement the interface).

- **Only prose is sent**, one text per paragraph, heading, list item or table cell. Fenced code, `<a id>` anchors,
  HTML comments (audiences, tags), inline code, link and image targets, attributes, inline HTML and URLs stay as they
  are; relative links get the `../` of the translation folder.
- **UI labels follow the application.** A bold label (`**Settings**`, `**Administration → Users**`) that the
  application's catalogues translate (`glossary_domains`, default `messages`) takes the label of the translated
  interface instead of a free translation.
- **People win.** A written file starts with `<!-- machine-translated -->`. Remove that line once someone has
  reviewed the chapter: the command then leaves it alone (it reports it as edited by a person) and an outdated
  reviewed chapter is updated by hand, unless you pass `--force`.
- Costs stay small: an up-to-date chapter is never sent again; only a changed source re-sends its chapter.

### Key, URL and timeouts from the database or your own store

1.16 (REQ-RUNTIME-004): the key, URL, timeouts and formality are read through
`Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface` on every provider request, so you can change or
rotate them without a deploy or a worker restart ([CONFIGURATION](CONFIGURATION.md#runtime-settings)):

```yaml
nowo_manual_kit:
    settings:
        instance_settings: true             # the "manual_kit" Instance Settings section (key encrypted)
    machine_translation:
        provider: deepl                     # env-only: chooses the service, never from the database
        api_key: '%env(DEEPL_API_KEY)%'     # fallback when the section has no key (DEEPL_API_KEY= in .env)
```

Or serve them yourself (a secret manager, a per-tenant table):

```php
use Nowo\ManualKitBundle\Settings\ManualKitConfig;
use Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface;

final readonly class VaultManualKitConfigProvider implements ManualKitConfigProviderInterface
{
    public function __construct(private Vault $vault) {}

    public function current(): ManualKitConfig
    {
        return new ManualKitConfig(machineTranslationApiKey: $this->vault->read('deepl'), machineTranslationFormality: 'less');
    }
}
```

```yaml
# config/services.yaml
Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface: '@App\Manual\VaultManualKitConfigProvider'
```

Whatever the source, the bundle validates and clamps the values; a missing or malformed key or URL stops the command
before anything is sent, and the error names the setting, never its value.

## Linking from the application

`manual_href()` takes a path relative to the docs root, the way the repository links:

```twig
<a href="{{ manual_href('manual/02-dashboard.md#filters') }}"
   {% if manual_is_external('manual/02-dashboard.md') %}target="_blank" rel="noopener"{% endif %}>Help</a>
```

A chapter listed in the manifest opens in-app (when `in_app` is on); anything else opens `docs_url` + the path.

1.13: links are built in the [root](CONFIGURATION.md#roots) of the page (a chapter page's `manual_root`), else of the
request's firewall, else the default root. `manual_href()` opens in-app only the chapters of that root;
`manual_index_path()` is the root's index (use it instead of `path('nowo_manual_index')` in templates shared by roots).

## Section prefixes (link context)

1.20. An application with several areas, each with its own side menu (`/dashboard`, `/customers`, `/developer`,
`/organizations/{uuid}`), can serve the same manual under each area's prefix, so a reader who opens Help from an area
stays in it. Import the routes once per prefix with a `_manual_link_context` default
([CONFIGURATION](CONFIGURATION.md#link-context)); a host may import them as many times as it needs, each under its own
prefix and `name_prefix`.

On a page with a link context every link the bundle prints carries the prefix: links between chapters, images, the
index, the navigation, previous / next, breadcrumbs, redirects and the anchor maps, and `manual_chapter_path()`,
`manual_index_path()` and `manual_href()` in your templates. The chapter is rendered, and cached, once per context:
a chapter opened under `/customers` never shows `/developer` links, and with a prefix such as
`/organizations/{organization}` each organization has its own entry.

The context is read per request. Your own code renders under one with the renderer port:

```php
use Nowo\ManualKitBundle\Render\LinkContextAwareManualRendererInterface;
use Nowo\ManualKitBundle\Routing\ManualLinkContext;

$rendered = $renderer->renderInContext($chapter, $reader, new ManualLinkContext('/customers'));
```

To compute the context yourself (from the area of the request, say), alias the port:

```php
use Nowo\ManualKitBundle\Routing\ManualLinkContext;
use Nowo\ManualKitBundle\Routing\ManualLinkContextResolverInterface;
use Symfony\Component\HttpFoundation\Request;

final readonly class AreaLinkContextResolver implements ManualLinkContextResolverInterface
{
    public function linkContext(Request $request): ?ManualLinkContext
    {
        $area = $request->attributes->get('_area');

        return is_string($area) ? new ManualLinkContext('/' . $area) : null;
    }
}
```

Authorize the area or organization of the request before the manual controller runs (the bundle does not check it;
see [CONFIGURATION](CONFIGURATION.md#link-context)). Keep it stateless (FrankenPHP worker mode): read everything from the request, and put the tenant of the request in
the prefix whenever the links hold one. Links the same HTML carries elsewhere (search results, exports, e-mails) keep
the original addresses: the search and the cache warmer render without a context.

## Templates

- **Frame the default page in your layout:** `layout: 'base.html.twig'` (blocks `title`, `stylesheets`, `body`).
- **Override the bundle template:** `templates/bundles/NowoManualKitBundle/chapter.html.twig`, extending
  `@!NowoManualKitBundle/chapter.html.twig` to change one block, or replacing it.
- **Use your own template:** `template: 'manual/chapter.html.twig'` with the variables `rendered`, `chapters`,
  `previous`, `next` ([CONFIGURATION — template](CONFIGURATION.md#template)).

Keep `rendered.html|raw` inside an element with the class `manual-prose` and the lightbox markup if you want the
default styles and zoom. Details: [TEMPLATES.md](TEMPLATES.md).

## Styling

`manual.css` paints everything from custom properties declared on `:root`; set them in your stylesheet:

| Property | Default | Used for |
| --- | --- | --- |
| `--nowo-manual-ink` | `#1f2933` | Text; mixed for code, table and rule tints |
| `--nowo-manual-mist` | `#f4f6f8` | Hover and current-chapter backgrounds, notices, table stripes |
| `--nowo-manual-sand` | `#d9dee3` | Borders and rules |
| `--nowo-manual-accent` | `#2f6f5e` | Notice and blockquote edge, focus ring |
| `--nowo-manual-accent-deep` | `#22524a` | Current chapter, links, pager |
| `--nowo-manual-surface` | `#ffffff` | Declared for overrides (no default rule uses it) |
| `--nowo-manual-radius` | `0.75rem` | "On this page" box, figures, lightbox |
| `--nowo-manual-radius-control` | `0.5rem` | Chapter links, notices, inline code |
| `--nowo-manual-header-height` | `0px` | Offset of the sticky chapter list and of anchored headings under a fixed header |

## Lightbox

`manual_lightbox_controller.ts` (Stimulus peer): a click on a figure opens it full size in a native `<dialog>` with its
caption (the figcaption, else the alt text), previous / next across the chapter's figures (buttons and ← →), Escape, the
backdrop or the close button to leave. Register it as `nowo-manual-lightbox`:

```ts
// assets/controllers/nowo_manual_lightbox_controller.ts
export { default } from '../../vendor/nowo-tech/manual-kit-bundle/src/Resources/assets/stimulus-peers/manual_lightbox_controller';
```

It needs `@hotwired/stimulus` in your application. Without a Stimulus build, set `standalone_lightbox: true`: the
default template then loads `asset('js/manual-lightbox.js', 'nowo_manual_kit')`, a Vite IIFE of Stimulus plus this
controller ([CONFIGURATION](CONFIGURATION.md#standalone_lightbox)). Captions are set with `textContent`, never HTML.

## Search

With `nowo-tech/search-kit-bundle` installed, `Nowo\ManualKitBundle\Search\ManualSearchProvider` adds a "Manual" group
to the header search: chapters whose title or manifest `tags` match, then `##` – `####` sections whose heading or
section tags match, among the chapters the viewer may read, in the request locale. 1.13: there is no shared index; each
query is answered for the reader of the request — the [root](CONFIGURATION.md#roots) of its firewall and the audiences
the user holds — so chapters and blocks of other audiences or roots never match. Every word of the query must match
(case and accents ignored). Section tags go right under the heading and stay invisible on GitHub:

```markdown
## Reset your password
<!-- tags: forgot, contraseña, login -->
```

The group label is the translation `search.group`; the subtitle of a chapter is `title · group.<key>`.

**Synonyms (1.15).** The header group matches the synonym alternatives SearchKit's engine adds to the query
(`SearchQuery::terms()`, with `nowo_search_kit.synonyms.enabled`): `contrasena` can find a section tagged `password`.
For a search box of your own, inject `Nowo\ManualKitBundle\Search\ManualSearch` — it needs no SearchKit:

```php
public function search(Request $request, ManualSearch $search): Response
{
    $result = $search->search($request->query->getString('q'), 20); // ?ManualSearchResult for the current reader

    return $this->render('help/search.html.twig', ['hits' => $result?->hits ?? []]); // title, url, subtitle, icon, section (1.18: locale, fallback)
}
```

`search()` adds the alternatives of `ManualSynonymsInterface` in the request locale: SearchKit's synonyms when it is
registered with synonyms on, or your own service aliased to the interface. Synonyms only widen what matches: the
chapters, sections and blocks the reader may not open never match, with or without them.

**Fallback locales (1.18).** With `search.fallback_locales` ([CONFIGURATION](CONFIGURATION.md#search)), the search
looks in the request locale first, then in each fallback locale:

```yaml
nowo_manual_kit:
    search:
        fallback_locales: [en]
```

- One hit per chapter and per section (its URL and anchor): the request locale's hit wins, and fallback hits come after
  every request-locale hit (chapters, then sections, per locale). The limit applies after the merge.
- Every hit carries the language of its text: `ManualSearchHit::$locale` (`es`, `en`) and `$fallback` (the text is not
  in the request locale; with fallback locales on, an untranslated chapter served from the source counts too). The
  SearchKit group shows a neutral badge with the locale (`EN`) on those rows; mark them the same way in a search page
  of your own (`{% if hit.fallback %}<span lang="{{ hit.locale }}">{{ hit.locale|upper }}</span>{% endif %}`).
- The same access rules hold in every locale: the audiences and `ManualAccessInterface::canReadChapter()` are decided
  once per chapter, on its request-locale copy, and only a readable chapter is looked at in another locale.
- No extra read per locale: the catalog is read once for all locales (`MultiLocaleManualCatalogInterface::allIn()`,
  implemented by `ManualCatalog`; a catalog of your own without it is read once per locale), and the host rule is called
  once per chapter. Rendering stays per chapter and locale, from the rendered-chapter cache.
- A hit links to the chapter in the reader's own locale (the manual is always shown in it): a section found only in the
  English text opens the chapter with that anchor, which a translated page may not have.

**A retriever of your own (1.18).** An assistant that answers from the manual (an "ask the manual" retriever) should
read what the search reads: inject `Nowo\ManualKitBundle\Search\ManualSearchChapters` instead of filtering
`ManualCatalogInterface::all()` yourself.

```php
$root   = $roots->resolve($request);                       // ManualRootResolver
$reader = $root === null ? null : $readers->reader($root); // ManualReaderResolverInterface
foreach ($reader === null ? [] : $chapters->readable($reader, $request?->getLocale()) as $entry) {
    // $entry->chapter (render it with ReaderAwareManualRendererInterface::renderFor($entry->chapter, $reader)),
    // $entry->rank (0 = request locale, then each fallback locale), $entry->fallback, $entry->locale().
    // Keep the first item per "slug#anchor" and rank lower ranks first.
}
```

The list is already filtered by audience and by the host rule, in manual order per rank, and holds no file twice.

## Services for your own code

| Service | Use |
| --- | --- |
| `ManualCatalog` | `all(?locale)`, `visible(admin, ?locale)`, `find(slug, ?locale)`, `neighbours()`, `sourceHash()`. 1.19: the read of `manifest.yaml` is kept per instance and checked against the files on every call (manifest by stat and content hash, chapter and translation files, `include` folders by stat), so call it as often as you need: a kept `find()` costs about 0.2–0.5 ms with 118 chapters and 7 locales, a fresh read about 6 ms |
| `ManualRenderer` | `render(ManualChapter, admin)` → `RenderedManualChapter` (`html`, `toc` with ids and tags); 1.13 `renderFor(ManualChapter, ManualReader)`; 1.20 `renderInContext(ManualChapter, ManualReader, ?ManualLinkContext)`; `audienceFiltered()`, `audiencesFiltered()` |
| `Routing\ManualLinkContextResolverInterface` | 1.20: `linkContext(request)` → the `ManualLinkContext` (section prefix) of a request, or null |
| `ManualAccess` | `canRead()`, `isAdmin()` with the configured roles |
| `Audience\ManualReaderResolverInterface` | 1.13: `reader(ManualRoot)` → the `ManualReader` (root + audiences held) of the current user, or null |
| `Audience\ManualAudiences` | 1.13: `names()`, `root(name)`, `defaultRoot()`, `canSee(chapter, reader)`, `belongsTo(chapter, root)` |
| `Audience\ManualRootResolver` | 1.13: `resolve(request)` / `forRoute(request)` → the `ManualRoot` of a request |
| `TranslationAudit` | `run()` (what `nowo:manual:check` prints), `stamp(slug, locale)`, `anchors(markdown)` |
| `Settings\ManualKitConfigProviderInterface` | 1.16: `current()` → `ManualKitConfig`, the runtime machine translation settings (alias it to replace the source); `Settings\ManualKitSettings::SETTINGS` lists every env-style setting |
| `Redirect\ChapterRedirectsInterface` | 1.11: `chapterTarget(slug)`, `movedAnchors(page, from)`, `ownAnchors(page)`, `rules()` — the compiled redirect map |

A useful application test renders every chapter for every audience and asserts that every in-app link, anchor and image
resolves, and that each `manual/x.md#anchor` your templates reference exists.

## Using it from a DDD / hexagonal application

ManualKit is a **presentation** module: an in-app help UI (controller, Twig, routes, an optional SearchKit group)
over a read-only catalog of Markdown files in `docs/manual`. It has no Doctrine entities, no persistence and no host
entity types in its API, so your domain never has to know about it.

**Keep the domain free of the bundle**

- Import its routes and templates in your UI layer only (`@NowoManualKitBundle/Resources/config/routes.php`,
  `manual_href()` / `manual_chapter_path()` in Twig).
- Access is decided by Symfony security, not by a user class: `role` and `admin_role` are any `isGranted()`
  attribute. Map them to your own voter (e.g. `role: MANUAL_READ`) to put your access policy behind your ACL.
- Per-chapter rules from your domain (plan, tenant, feature flag) go behind
  `Security\ManualChapterAccessCheckerInterface` (1.9): alias it to your adapter. It is asked after the built-in
  `audience: admin` rule, for every chapter in the navigation, previous / next, sub-pages, search, images and the page
  itself (a refused chapter is a 404 and hides its sub-pages; once a chapter is refused, an image is only served when
  it appears in a chapter the viewer may open, for administrators too). The default allows every chapter the roles
  allow. The checker is a shared service: read the current user / plan / tenant on every call (no state kept between
  requests in a worker) and keep it cheap, it runs once per chapter per page and per search.
- To replace the whole policy, alias `Security\ManualAccessInterface` (`canRead()`, `isAdmin()`,
  `canReadChapter()`); the default is `ManualAccess`. The bundle still enforces `audience: admin` itself
  (`isAdmin()` decides), so your `canReadChapter()` can only narrow access.
- The redirect map (1.11) is a port too: `Redirect\ChapterRedirectsInterface`, default `ChapterRedirectMap`
  compiled from config at container build. To keep the map in your own store, alias the interface to an adapter;
  build it with `ChapterRedirectMap::fromRules($rules)` (same validation: internal slugs only, no cycle, chains
  collapsed) and keep it immutable for the life of the process. Its values are plain VOs (`RedirectTarget`).
- If application code needs manual data (a "help" link, a list of chapters), wrap `ManualCatalog` /
  `ManualRenderer` behind a port of your own; their results are value objects (`ManualChapter`,
  `RenderedManualChapter`, `TranslationState`), never entities.

```php
// A per-chapter rule (infrastructure layer) over your application port
final readonly class PlanChapterAccess implements \Nowo\ManualKitBundle\Security\ManualChapterAccessCheckerInterface
{
    public function __construct(private CurrentPlan $plan) {} // your port

    public function canReadChapter(\Nowo\ManualKitBundle\Model\ManualChapter $chapter): bool
    {
        return $chapter->group !== 'billing' || $this->plan->includesBilling();
    }
}
```

```yaml
services:
    Nowo\ManualKitBundle\Security\ManualChapterAccessCheckerInterface: '@App\Help\PlanChapterAccess'
```

```php
// Your port (application layer)
interface HelpLinks
{
    public function chapterUrl(string $slug, ?string $locale = null): ?string;
}

// Your adapter (infrastructure layer)
final readonly class ManualKitHelpLinks implements HelpLinks
{
    public function __construct(
        private \Nowo\ManualKitBundle\Catalog\ManualCatalog $catalog,
        private \Nowo\ManualKitBundle\Security\ManualAccessInterface $access,
        private \Symfony\Component\Routing\Generator\UrlGeneratorInterface $urls,
    ) {
    }

    public function chapterUrl(string $slug, ?string $locale = null): ?string
    {
        $chapter = $this->catalog->find($slug, $locale);
        if ($chapter === null || !$this->access->canReadChapter($chapter)) {
            return null;
        }

        return \Nowo\ManualKitBundle\Routing\ManualRoutes::generate($this->urls, $chapter);
    }
}
```

**Ports and extension points**

| Point | Kind | Use |
| --- | --- | --- |
| `Translation\MachineTranslatorInterface::translate(list<string>, source, target): list<string>` | SPI | Machine translation for `nowo:manual:translate`: DeepL and LibreTranslate built in, or yours with `machine_translation.provider: service` + `service: <id>` (1.9) |
| `Security\ManualChapterAccessCheckerInterface::canReadChapter(ManualChapter)` | SPI (alias) | Per-chapter rule of the host (1.9); default allow-all |
| `Security\ManualAccessInterface` | port (alias) | The whole access policy (1.9); default `ManualAccess` (roles + chapter rule) |
| `role`, `admin_role` | security attributes | Hook your voter / ACL |
| `Search\ManualSearchProvider` | SearchKit `SearchProviderInterface` | "Manual" group in the global search, only when SearchKit is installed |
| `Search\ManualSearch` | service | 1.15: the manual search for your own search box, without SearchKit |
| `Search\ManualSearchChapters::readable(reader, ?locale)` | service | 1.18: the chapters a search looks in (request locale, then `search.fallback_locales`), access rules applied: for a retriever of your own |
| `Catalog\MultiLocaleManualCatalogInterface::allIn(locales)` | optional port | 1.18: chapters of several locales from one index read; implement it on a catalog of your own |
| `Search\ManualSynonymsInterface::alternatives(text, ?locale)` | port (alias) | 1.15: synonyms of the manual's own search; default SearchKit's when installed with synonyms on, else none |
| `template`, `layout`, `templates/bundles/NowoManualKitBundle/` | config / Twig | Your own page and layout |
| `cache` | config | Cache pool for rendered chapters |

**Known limitations**

- Links to a chapter refused by your per-chapter rule, inside the text of another chapter, stay links (rendered
  chapters are cached per audience, not per user) and lead to a 404.
- The bundle dispatches no events (chapter viewed, translation written).
- Chapters are read from the filesystem only; `ManualChapter::$path` is an absolute file path.
- `ManualCatalog` and `ManualRenderer` are final classes without interfaces; wrap them behind your own port.

## Browser console

The bundle's script logs one line when it loads (`📦 [manual-kit/<script>] script loaded, build: 2026-11-23 14:05 UTC`) so a developer can tell which build a page runs. To silence it, set `<html data-nowo-console="quiet">` or `globalThis.NOWO_CONSOLE = 'quiet'` before the script loads; nothing is printed then. The default is unchanged.
