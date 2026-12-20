# FrankenPHP worker mode audit (kernel not reset between requests)

| Field | Value |
|-------|-------|
| Package | `nowo-tech/manual-kit-bundle` (`symfony-bundle`) |
| Audited revision | `v1.9.0` (kept-alive test added 2026-11-12; earlier review kept below) |
| Audit date | 2026-11-12 (earlier audit dates kept in the history) |
| Method | Manual review of every service under `src/` + Igor deep audit (`make igor`) + PHPStan FrankenPHP rulesets |
| **Verdict** | ✅ **Viable under scenario B** — every service is stateless; rendered chapters live in the configured cache pool |

## Table of contents

- [Execution model assumed](#execution-model-assumed)
- [Summary](#summary)
- [Services reviewed](#services-reviewed)
- [Kept-alive test (REQ-RUNTIME-002)](#kept-alive-test-req-runtime-002)
- [Rules for future code](#rules-for-future-code)

## Execution model assumed

FrankenPHP worker mode boots the Symfony kernel once per worker and serves many requests with the same container. This
audit assumes the **strict** variant: the kernel is **not** rebooted between requests.

- **A — kernel not rebooted, `services_resetter` still runs:** services tagged `kernel.reset` are reset between requests.
- **B — no reset at all:** any per-request state kept in a service leaks into the next request.

A bundle that is safe under **B** is safe under **A** and under classic mode / PHP-FPM.

## Summary

| Area | Status | Notes |
|------|--------|-------|
| Mutable state in shared services | ✅ | 1.19: `ManualCatalog` keeps its read of the manual files (the manifest tree and the chapters of each locale, at most one list per configured locale plus the source one): no request, reader or user data. Every call checks the stamps of the files it read (manifest by stat + content hash, chapter / translation / external files and `include` folders by stat, wildcard folders expanded; a file whose mtime or ctime is in the last two seconds is not trusted) and reads again on a change, so a worker that is never reset serves no old manifest; it also implements `ResetInterface` (`kernel.reset`). `ManualRenderer`, `ManualAccess`, `ManualController`, `TranslationAudit`, `ManualSearchProvider`, `ManualSearch`, `ManualSearchChapters` (1.18) and both commands are `final readonly`; `ManualLinkExtension` holds only readonly injected collaborators and configuration. The CommonMark environment and the sanitiser are built per render, never kept. |
| Caches | ✅ | Rendered chapters in the configured pool (`cache`, default `cache.app`), keyed by chapter, locale, translation state, audience, file mtime / size, manifest mtime and base URL — a file change is picked up without a worker restart. 1.19: the catalog keeps its read in memory and checks the files on each call (see above). `nowo:manual:redirects` keeps the rendered link targets for one run in a local of the command, never in a service. |
| Static properties / `static` locals | ✅ | None |
| Request / user / locale captured in services | ✅ | The controller and the search provider read the request locale and the authorisation checker per call; no service stores them. |
| Superglobals, `putenv`, `ini_set`, `setlocale`, `exit` | ✅ | None in `src/` |
| Blocking I/O and timeouts | ✅ | No outbound HTTP or subprocess; local file reads only. |
| PHPStan FrankenPHP rulesets | ✅ | `ruleset-classic.neon` + `ruleset-worker.neon` included in `phpstan.neon.dist` |
| Igor worker-state audit | ✅ | `make igor` in `release-check` (REQ-CS-008) |

## Services reviewed

| Service | State | Reset mechanism |
|---------|-------|-----------------|
| `ManualCatalog` (1.19) | `final`; readonly configuration plus the kept read of the manual files (no request data), bounded by the configured locales | stamps of the files checked on every call (a changed file → read again); `reset()` on `kernel.reset` |
| `ManualRenderer`, `ManualAccess`, `TranslationAudit`, `ManualSearchProvider`, `ManualSearchChapters` (1.18: the reader and locale are arguments; the seen-URL map is local to one search) | `final readonly`; injected collaborators and configuration only | none needed |
| `ManualController` | `final readonly`; the request, locale and user are read per call | none needed |
| `ManualAudiences`, `ManualReaderResolver`, `ManualRootResolver`, `ManualRouteLoader`, `AudienceCacheWarmer` (1.13) | `final readonly` (the loader: readonly configuration); configuration only. The reader (root + audiences) is a value object built per request from the authorisation checker and the request's route / firewall, never stored | none needed |
| `ChapterRedirectMap` (1.11) | `final readonly`; the redirect map compiled at container build (arrays passed as arguments), never written after construction; nothing read per request | none needed |
| `RedirectsCommand` (1.11) | CLI, `final readonly` | none needed |
| `ManualLinkExtension` | readonly injected collaborators and configuration | none needed |
| `CheckTranslationsCommand`, `StampTranslationCommand`, `TranslateManualCommand` | CLI, `final readonly` | none needed |
| Rendered chapters | configured cache pool (`cache.app` by default), key includes chapter, locale, translation state, audience, mtime / size | pool TTL / key change on file change |

## Kept-alive test (REQ-RUNTIME-002)

Test: `Nowo\ManualKitBundle\Tests\Integration\Worker\WorkerKeptAliveKernelTest` (`tests/Integration/Worker/WorkerKeptAliveKernelTest.php`). It uses one booted kernel (`TestKernel`: FrameworkBundle, SecurityBundle, TwigBundle and the bundle, in-memory users `alice` and `admin`) and drives `http_kernel` `handle()` + `terminate()` for the manual chapters in two locales. `services_resetter` / `kernel.reset` is **never** called. It runs 1,200 iterations alternating two users, asserts every response contains only its own data (nothing of the other user or of the previous iteration), and that memory growth after a 100-iteration warm-up stays below 4 MiB.

1.11: `WorkerRedirectsTest` (`tests/Integration/Worker/WorkerRedirectsTest.php`) does the same for the chapter
redirects: one kernel, never reset, 1,000 iterations alternating a member and an administrator and two locales over a
301 with `?moved_from`, a redirect to an admin chapter (404 for the member, 301 for the administrator) and pages
carrying the anchor map; every Location and page must match the reader and locale of its own request, memory growth
after warm-up below 4 MiB.

1.13: `WorkerAudiencesTest` (`tests/Integration/Worker/WorkerAudiencesTest.php`): one kernel with two real firewalls,
never reset, 900 iterations rotating a member, a developer (named audience) and a portal contact (second root); each
response holds only the chapters and blocks of its own reader and root, and memory growth after warm-up stays below
4 MiB.

1.19: `WorkerCatalogMemoTest` (`tests/Integration/Worker/WorkerCatalogMemoTest.php`): one kernel, never reset, two
requests with the manifest (a new chapter) and a chapter heading edited between them — the second request serves the
new chapter and the new title; and `services_resetter` drops the catalog's kept read. `ManualCatalogMemoTest` covers the
kept read, `reset()`, a manifest edited within the same second with the same size (content hash), two same-size writes
of a chapter in one second (racy window), a copy keeping an old mtime (ctime), a translation that appears, goes stale
or is removed, an unconfigured locale adding no kept list, a file or folder added to an `include` (also with a wildcard
folder), and that a kept `find()` is faster. `WorkerCatalogMemoTest` also alternates a member and an administrator on one
kept read.

Result: no state is carried between requests, so the bundle is **safe with kernel reset false**.

Rule 7: the bundle never clears or resets the host's default EntityManager (it has no persistence).

## Rules for future code

- Never memoize per-request data (locale, user, rendered HTML) in a service property; use the cache pool or the
  `Request`.
- Any outbound client added later needs explicit timeouts (REQ-RUNTIME-001).

Re-run this audit (and update the table) whenever services are added under `src/`.
