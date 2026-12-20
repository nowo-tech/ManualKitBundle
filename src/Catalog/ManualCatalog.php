<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Catalog;

use Nowo\ManualKitBundle\Audience\ManualAudiences;
use Nowo\ManualKitBundle\Model\ManualChapter;
use Nowo\ManualKitBundle\Model\TranslationState;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Service\ResetInterface;

use function array_filter;
use function array_key_exists;
use function array_map;
use function array_reverse;
use function array_unique;
use function array_values;
use function basename;
use function clearstatcache;
use function count;
use function dirname;
use function explode;
use function file_exists;
use function glob;
use function hash_file;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function json_encode;
use function max;
use function min;
use function realpath;
use function rtrim;
use function sort;
use function sprintf;
use function stat;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strpbrk;
use function substr;
use function time;
use function trim;

use const DIRECTORY_SEPARATOR;
use const GLOB_ONLYDIR;
use const JSON_UNESCAPED_SLASHES;

/**
 * The chapters of `{directory}/manifest.yaml` in order, with their audience, resolved for a locale.
 *
 * Only listed chapters are ever served (no path from the request reaches the filesystem). The root files are the
 * manual's source language; a translation lives in `{directory}/{locale}/{slug}.md` and carries
 * `<!-- translation-of: <hash> -->` — the {@see self::sourceHash()} of the source it was written from, so a changed
 * source marks it {@see TranslationState::Outdated}. A chapter without a translation is served from the source.
 *
 * 1.19: the read is kept per instance (the tree once, then the chapters of each locale once), so `find()`,
 * `children()` and the commands stop parsing the manifest on every call. Every call checks the files the read
 * depended on first — the manifest (its stat and a hash of its content), each chapter file, each translation file
 * that is or could be there, each `include` folder — and reads again when one changed, so a long-running worker
 * (FrankenPHP worker mode, kernel kept and never reset) never serves an old manifest or chapter. {@see self::reset()}
 * (tag `kernel.reset`) drops the memo between requests when the host resets services. Only what the files say is kept:
 * nothing of the request or the reader.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class ManualCatalog implements ManualCatalogInterface, MultiLocaleManualCatalogInterface, ResetInterface
{
    public const string MANIFEST = 'manifest.yaml';

    /** 1.13: the audience of a chapter whose manifest `audience` is malformed: no reader holds it. */
    private const string NOBODY = '-';

    /** 1.19: the stamp of a file modified too recently to be trusted (never equal to the next check). */
    private const string RACY = '!';

    /** A chapter slug (also a URL segment and a file name). */
    public const string SLUG = '/^[A-Za-z0-9-]+\z/';

    /** `<!-- translation-of: 1a2b3c4d5e6f -->` in a translated file. */
    public const string TRANSLATION_MARKER = '/<!--\s*translation-of:\s*([a-f0-9]{12})\s*-->/';

    /**
     * @param list<string> $locales the locales a translation may exist for (the source locale included or not)
     * @param ManualAudiences $audiences 1.13: the audience names a manifest row may use and the default audience
     */
    public function __construct(
        private readonly string $directory,
        private readonly string $sourceLocale = 'en',
        private readonly array $locales = [],
        private readonly ManualAudiences $audiences = new ManualAudiences(),
    ) {
    }

    /**
     * 1.19: the resolved tree of the last read, the problems it found and the stamp of every file it depended on.
     *
     * @var array{nodes: array<string, array{0: array{row: array<mixed>, external: string|null, parent: string|null, audience: list<string>}, 1: list<string>, 2: string}>, problems: list<string>, stamps: array<string, string>}|null
     */
    private ?array $tree = null;

    /**
     * 1.19: the chapters of each locale built from {@see self::$tree} (`''` = the source chapters, which every
     * locale without translations also reads: at most one entry per configured locale), with the stamps of the
     * locale's translation files.
     *
     * @var array<string, array{0: list<ManualChapter>, 1: array<string, string>}>
     */
    private array $lists = [];

    /**
     * 1.19: the stamps of the read in progress (filled in before each file is read).
     *
     * @var array<string, string>
     */
    private array $stamps = [];

    /**
     * 1.19: drops the kept read (tag `kernel.reset`). Not needed for freshness — every call checks the files — but it
     * keeps a worker from holding the manual between requests when the host resets services.
     */
    public function reset(): void
    {
        $this->tree   = null;
        $this->lists  = [];
        $this->stamps = [];
    }

    /**
     * Returns the manual directory.
     */
    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Returns the locale the source chapters are written in.
     */
    public function sourceLocale(): string
    {
        return $this->sourceLocale;
    }

    /**
     * @return list<string>
     */
    public function locales(): array
    {
        return $this->locales;
    }

    /**
     * @return list<ManualChapter>
     *
     * @phpstan-impure
     */
    public function all(?string $locale = null): array
    {
        return $this->scan([$locale])[0];
    }

    /**
     * 1.18: the chapters of each locale from one read of `manifest.yaml` (the tree is resolved once, each chapter's
     * file then per locale).
     *
     * @param list<string|null> $locales
     *
     * @return list<list<ManualChapter>>
     *
     * @phpstan-impure
     */
    public function allIn(array $locales): array
    {
        return $locales === [] ? [] : $this->scan(array_values($locales));
    }

    /**
     * 1.3: what the manifest asks for but cannot be served — a missing file, a pattern that matches nothing, a path
     * outside the docs root, a bad or repeated slug. The chapter is left out instead of failing the page;
     * `nowo:manual:check --strict` (or `--sources`) fails on these.
     *
     * @return list<string>
     *
     * @phpstan-impure
     */
    public function problems(): array
    {
        // 1.19: the source chapters built again (not kept): their problems also look at every translation file.
        $tree     = $this->tree();
        $problems = $tree['problems'];
        $this->build($tree['nodes'], null, $problems);

        return $problems;
    }

    /**
     * 1.19: the kept tree when no file it was read from changed since, else a new read.
     *
     * @return array{nodes: array<string, array{0: array{row: array<mixed>, external: string|null, parent: string|null, audience: list<string>}, 1: list<string>, 2: string}>, problems: list<string>, stamps: array<string, string>}
     */
    private function tree(): array
    {
        clearstatcache();
        if ($this->tree !== null && $this->unchanged($this->tree['stamps'])) {
            return $this->tree;
        }
        $this->lists        = [];
        $this->stamps       = [];
        [$nodes, $problems] = $this->read();
        $this->tree         = ['nodes' => $nodes, 'problems' => $problems, 'stamps' => $this->stamps];
        $this->stamps       = [];

        return $this->tree;
    }

    /**
     * @param array<string, string> $stamps
     */
    private function unchanged(array $stamps): bool
    {
        foreach ($stamps as $path => $stamp) {
            if ($stamp === self::RACY || $this->stamp($path) !== $stamp) {
                return false;
            }
        }

        return true;
    }

    /** 1.19: records what `$path` is right now, before the read uses it (so a later change is always seen). */
    private function depend(string $path): void
    {
        $this->stamps[$path] ??= $this->stamp($path);
    }

    /**
     * What a file or folder is: absent, or its inode, size, modification and change times (plus a hash of its content
     * for the manifest). A file modified in the last two seconds is not trusted: times are in whole seconds, so a
     * second write of the same size in the same second would otherwise go unseen.
     */
    private function stamp(string $path): string
    {
        // ZNR-I3: `@` — a file removed between the check and the read is simply absent (or a new stamp): read again.
        $stat = @stat($path);
        if ($stat === false) {
            return '-';
        }
        if (max($stat['mtime'], $stat['ctime']) >= time() - 1) {
            // Written (or its times set: `cp -p`, `rsync -t`, `tar x` keep an old mtime but not the ctime) this second
            // or the last one: another write in the same second would keep these times and maybe the size, so the
            // stamp is not trusted until the file settles (it is read again meanwhile).
            return self::RACY;
        }
        $stamp = $stat['ino'] . ':' . $stat['size'] . ':' . $stat['mtime'] . ':' . $stat['ctime'];

        // A failed hash (the file just went away) gives a stamp the next check cannot match: read again.
        return str_ends_with($path, '/' . self::MANIFEST) ? $stamp . ':' . @hash_file('xxh128', $path) : $stamp;
    }

    /**
     * The chapters of each locale from the kept tree (1.19: each locale built once, and again when the tree or one of
     * the locale's translation files changes).
     *
     * @param non-empty-list<string|null> $locales
     *
     * @return non-empty-list<list<ManualChapter>>
     */
    private function scan(array $locales): array
    {
        $tree  = $this->tree();
        $lists = [];
        foreach ($locales as $locale) {
            // A locale without translations reads the source chapters: one entry for all of them.
            $key = $locale !== null && $this->translates($locale) ? $locale : '';
            if (!isset($this->lists[$key]) || !$this->unchanged($this->lists[$key][1])) {
                $this->stamps = [];
                if ($key !== '') {
                    // Only this locale's translations: a change in another locale leaves this list kept.
                    foreach ($tree['nodes'] as $slug => [$entry, , $folder]) {
                        if ($entry['external'] === null) {
                            $this->depend($this->translationPath($slug, $key, $folder));
                        }
                    }
                }
                $stamps            = $this->stamps;
                $this->stamps      = [];
                $built             = [];
                $this->lists[$key] = [$this->depthFirst($this->build($tree['nodes'], $key === '' ? null : $key, $built)), $stamps];
            }
            $lists[] = $this->lists[$key][0];
        }

        return $lists;
    }

    /**
     * The manifest read once: the resolved tree and its problems (each file stamped before it is read).
     *
     * @return array{0: array<string, array{0: array{row: array<mixed>, external: string|null, parent: string|null, audience: list<string>}, 1: list<string>, 2: string}>, 1: list<string>}
     */
    private function read(): array
    {
        $manifestPath = $this->directory . '/' . self::MANIFEST;
        $this->depend($manifestPath);
        if (!is_file($manifestPath)) {
            return [[], [sprintf('%s not found in %s.', self::MANIFEST, $this->directory)]];
        }
        try {
            $manifest = Yaml::parseFile($manifestPath);
        } catch (ParseException $e) {
            return [[], [sprintf('%s cannot be parsed: %s', self::MANIFEST, $e->getMessage())]];
        }
        $rows = is_array($manifest) && is_array($manifest['chapters'] ?? null) ? $manifest['chapters'] : [];

        /** @var array<string, array{row: array<mixed>, external: string|null, parent: string|null, audience: list<string>}> $entries */
        $entries  = [];
        $problems = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                $problems[] = sprintf('%s: chapter #%s is not a mapping.', self::MANIFEST, (string) $index);

                continue;
            }
            // 1.6: `parent` puts the row's chapters under another chapter (their files may sit in its sub-folder).
            $parent = $row['parent'] ?? null;
            if ($parent !== null && (!is_string($parent) || preg_match(self::SLUG, $parent) !== 1)) {
                $problems[] = sprintf('%s: the parent %s is not a chapter slug; the row is left out.', self::MANIFEST, json_encode($parent, JSON_UNESCAPED_SLASHES));

                continue;
            }
            foreach ($this->sources($row, $problems, $parent !== null) as [$slug, $external]) {
                if (isset($entries[$slug])) {
                    $problems[] = sprintf('%s: the slug "%s" is listed twice; the second one is left out.', self::MANIFEST, $slug);

                    continue;
                }
                $entries[$slug] = ['row' => $row, 'external' => $external, 'parent' => $parent, 'audience' => $this->audienceOf($slug, $row, $problems)];
            }
        }

        // 1.6: the tree — every ancestor known, no cycle, at most MAX_DEPTH levels, a file for every nested chapter.
        /** @var array<string, false|list<string>> $ancestry */
        $ancestry = [];
        foreach ($entries as $slug => $entry) {
            $this->ancestry($slug, $entries, $ancestry, $problems);
        }
        $nodes = [];
        foreach ($entries as $slug => $entry) {
            $ancestors = $ancestry[$slug];
            if ($ancestors === false) {
                continue;
            }
            $folder = '';
            if ($entry['external'] === null && $ancestors !== []) {
                $folder = $this->nestedFolder($slug, $ancestors);
                if ($folder === null) {
                    $problems[]      = sprintf('%s lists "%s", which has no Markdown file (looked in %s/ and at the manual root).', self::MANIFEST, $slug, implode('/', $ancestors));
                    $ancestry[$slug] = false;

                    continue;
                }
            }
            $nodes[$slug] = [$entry, $ancestors, $folder];
            // 1.19: what the source chapter is built from (each locale stamps its own translations, see scan()).
            if ($entry['external'] === null) {
                $this->depend($this->sourcePath($slug, $folder));
            }
        }

        return [$nodes, $problems];
    }

    /**
     * The chapters of the resolved tree in one locale (manifest order).
     *
     * @param array<string, array{0: array{row: array<mixed>, external: string|null, parent: string|null, audience: list<string>}, 1: list<string>, 2: string}> $nodes
     * @param list<string> $problems
     *
     * @return array<string, ManualChapter>
     */
    private function build(array $nodes, ?string $locale, array &$problems): array
    {
        $built = [];
        foreach ($nodes as $slug => [$entry, $ancestors, $folder]) {
            // A chapter whose ancestor was left out (no file) goes with it.
            foreach ($ancestors as $ancestor) {
                if (!isset($nodes[$ancestor])) {
                    continue 2;
                }
            }
            $row                     = $entry['row'];
            $external                = $entry['external'];
            [$path, $served, $state] = $external === null ? $this->resolve($slug, $locale, $folder) : [$external, $this->sourceLocale, TranslationState::Source];
            if ($external === null && $locale === null) {
                foreach ($this->locales as $translated) {
                    $file = $this->translates($translated) ? $this->translationPath($slug, $translated, $folder) : null;
                    if ($file !== null && is_file($file) && !$this->insideManual($file)) {
                        $problems[] = sprintf('%s: the %s translation of "%s" resolves outside %s; it is ignored.', self::MANIFEST, $translated, $slug, $this->directory);
                    }
                }
            }
            $top = $ancestors === [] ? $row : $nodes[$ancestors[0]][0]['row'];
            // A child inherits its parent's audience and group and may only narrow the audience: a reader needs one
            // audience of every level (1.13). `adminOnly` (1.12): some level is not for every member.
            $levels    = [];
            $adminOnly = false;
            foreach ([...$ancestors, $slug] as $own) {
                $levels[]  = $nodes[$own][0]['audience'];
                $adminOnly = $adminOnly || !in_array(ManualAudiences::MEMBER, $nodes[$own][0]['audience'], true);
            }
            if ($ancestors !== [] && is_string($row['group'] ?? null) && $row['group'] !== ($top['group'] ?? 'using')) {
                $problems[] = sprintf('%s: chapter "%s" sits under "%s" and takes its group; its own group "%s" is ignored.', self::MANIFEST, $slug, $ancestors[0], $row['group']);
            }
            $built[$slug] = new ManualChapter(
                $slug,
                is_string($top['group'] ?? null) ? $top['group'] : 'using',
                $adminOnly,
                is_string($row['icon'] ?? null) ? $row['icon'] : 'tabler:book',
                $this->title($path, $slug),
                $path,
                is_array($row['tags'] ?? null) ? array_values(array_filter(array_map(strval(...), $row['tags']), static fn (string $tag): bool => trim($tag) !== '')) : [],
                $served,
                $state,
                $external !== null,
                $external === null ? $this->manualDir($folder) : $this->docsDir($external),
                is_int($row['toc_depth'] ?? null) ? max(2, min(4, $row['toc_depth'])) : 4,
                $ancestors,
                [],
                $folder,
                $levels,
            );
        }

        return $built;
    }

    /**
     * 1.13: the audiences of a manifest row (`audience: admin`, `audience: admin, developer` or a YAML list; none = the
     * default audience). Deny by default: an unknown name stays in the list — no root serves it, so it adds no reader
     * — and is reported (the container build fails on it, see {@see AudienceManifestValidator}); a malformed value
     * becomes an audience nobody holds.
     *
     * @param array<mixed> $row
     * @param list<string> $problems
     *
     * @return list<string>
     */
    private function audienceOf(string $slug, array $row, array &$problems): array
    {
        if (!array_key_exists('audience', $row)) {
            return [$this->audiences->defaultAudience()];
        }
        $audiences = ManualAudiences::parse($row['audience']);
        if ($audiences === null) {
            $problems[] = sprintf('%s: chapter "%s" has an invalid audience %s (a name, "a, b" or a list of names); it is shown to nobody.', self::MANIFEST, $slug, json_encode($row['audience'], JSON_UNESCAPED_SLASHES));

            return [self::NOBODY];
        }
        $unknown = array_values(array_filter($audiences, fn (string $audience): bool => !$this->audiences->isKnown($audience)));
        if ($unknown !== []) {
            $problems[] = sprintf('%s: chapter "%s" names the unknown audience %s (known: %s); it is shown to nobody but readers of its other audiences.', self::MANIFEST, $slug, ManualAudiences::quote($unknown), ManualAudiences::quote($this->audiences->names()));
        }

        return $audiences;
    }

    /**
     * The slugs above `$slug`, top-level first, or false (with a problem) for an unknown parent, a cycle, a tree
     * deeper than {@see ManualChapter::MAX_DEPTH} or the home page in the tree.
     *
     * @param array<string, array{row: array<mixed>, external: string|null, parent: string|null, audience: list<string>}> $entries
     * @param array<string, false|list<string>> $ancestry memo, filled in
     * @param list<string> $problems
     *
     * @return false|list<string>
     */
    private function ancestry(string $slug, array $entries, array &$ancestry, array &$problems): array|false
    {
        $chain  = [];
        $cursor = $entries[$slug]['parent'];
        while ($cursor !== null) {
            if ($cursor === $slug || in_array($cursor, $chain, true)) {
                $problems[] = sprintf('%s: the parents of "%s" form a cycle; it is left out.', self::MANIFEST, $slug);

                return $ancestry[$slug] = false;
            }
            if (!isset($entries[$cursor])) {
                $problems[] = sprintf('%s: chapter "%s" has an unknown parent "%s"; it is left out.', self::MANIFEST, $slug, $cursor);

                return $ancestry[$slug] = false;
            }
            $chain[] = $cursor;
            if (count($chain) >= ManualChapter::MAX_DEPTH) {
                $problems[] = sprintf('%s: chapter "%s" is nested deeper than %d levels; it is left out.', self::MANIFEST, $slug, ManualChapter::MAX_DEPTH);

                return $ancestry[$slug] = false;
            }
            $cursor = $entries[$cursor]['parent'];
        }
        if ($chain !== [] && ($slug === ManualChapter::HOME || in_array(ManualChapter::HOME, $chain, true))) {
            $problems[] = sprintf('%s: the home page (%s) cannot have a parent or children; "%s" is left out.', self::MANIFEST, ManualChapter::HOME, $slug);

            return $ancestry[$slug] = false;
        }

        // The walk above meets every reason an ancestor could be left out (unknown, cycle, depth, home page).
        return $ancestry[$slug] = array_reverse($chain);
    }

    /**
     * 1.6: where a nested chapter's file lives — `{directory}/{ancestors…}/{slug}.md` when it exists, else the manual
     * root — or null. Slugs are `[A-Za-z0-9-]+`, so the folder cannot climb out of the manual; a symbolic link that
     * points outside it is refused too.
     *
     * @param list<string> $ancestors
     */
    private function nestedFolder(string $slug, array $ancestors): ?string
    {
        $folder = implode('/', $ancestors);
        foreach ([$folder, ''] as $candidate) {
            $file = $this->sourcePath($slug, $candidate);
            $this->depend($file);
            if (is_file($file) && $this->insideManual($file)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * 1.6: the translation file of a chapter when the commands may write it — null when the file, or the nearest
     * existing folder on its way, resolves (links followed) outside the manual.
     */
    public function writableTranslationPath(string $slug, string $locale, string $folder = ''): ?string
    {
        $path = $this->translationPath($slug, $locale, $folder);
        if (file_exists($path) || is_link($path)) {
            return $this->insideManual($path) ? $path : null;
        }
        $existing = dirname($path);
        while (!is_dir($existing) && dirname($existing) !== $existing) {
            $existing = dirname($existing);
        }
        $root = realpath($this->directory);
        $real = realpath($existing);

        return $root !== false && $real !== false && ($real === $root || str_starts_with($real, $root . DIRECTORY_SEPARATOR)) ? $path : null;
    }

    /** Whether a file resolves (links followed) inside the manual directory. */
    private function insideManual(string $file): bool
    {
        $root = realpath($this->directory);
        $path = realpath($file);

        return $root !== false && $path !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }

    /** The docs-root folder of a manual file: `manual`, or `manual/guide` for a file of a sub-folder. */
    private function manualDir(string $folder): string
    {
        return basename($this->directory) . ($folder === '' ? '' : '/' . $folder);
    }

    /**
     * Every chapter followed by its descendants (manifest order among siblings), the titles of the ancestors filled in.
     *
     * @param array<string, ManualChapter> $built
     *
     * @return list<ManualChapter>
     */
    private function depthFirst(array $built): array
    {
        /** @var array<string, list<ManualChapter>> $children */
        $children = [];
        foreach ($built as $chapter) {
            $children[$chapter->parent() ?? ''][] = $chapter;
        }
        $ordered = [];
        $walk    = static function (string $parent, array $titles) use (&$walk, &$ordered, $children): void {
            $titles = array_values(array_map(strval(...), $titles));
            foreach ($children[$parent] ?? [] as $chapter) {
                $ordered[] = $titles === [] ? $chapter : new ManualChapter(
                    $chapter->slug,
                    $chapter->group,
                    $chapter->adminOnly,
                    $chapter->icon,
                    $chapter->title,
                    $chapter->path,
                    $chapter->tags,
                    $chapter->locale,
                    $chapter->translation,
                    $chapter->external,
                    $chapter->docsDir,
                    $chapter->tocDepth,
                    $chapter->ancestors,
                    $titles,
                    $chapter->folder,
                    $chapter->audienceLevels,
                );
                $walk($chapter->slug, [...$titles, $chapter->title]);
            }
        };
        $walk('', []);

        return $ordered;
    }

    /**
     * The chapters one manifest row stands for: `{slug}` (the manual's own file), `{slug, file}` (1.2: one file of the
     * docs root) or `{include}` (1.3: a glob or a folder of the docs root, one chapter per Markdown file, slug from the
     * file name).
     *
     * @param array<mixed> $row
     * @param list<string> $problems
     * @param bool $nested 1.6: the row has a `parent`, so its file is looked for once the tree is known
     *
     * @return list<array{0: string, 1: string|null}> slug, external path (null = `{directory}/{slug}.md`)
     */
    private function sources(array $row, array &$problems, bool $nested = false): array
    {
        if (is_string($row['include'] ?? null)) {
            $files = $this->included($row['include'], $problems);

            return array_map(static fn (string $file): array => [self::slugFor($file), $file], $files);
        }
        $slug = $row['slug'] ?? null;
        if (!is_string($slug) || preg_match(self::SLUG, $slug) !== 1) {
            $problems[] = sprintf('%s: a chapter needs a slug made of letters, digits and dashes (or an include).', self::MANIFEST);

            return [];
        }
        if (is_string($row['file'] ?? null)) {
            $file = $this->externalFile($row['file']);
            if ($file === null) {
                $problems[] = sprintf('%s: the file of "%s" (%s) must be an existing Markdown file inside %s.', self::MANIFEST, $slug, $row['file'], dirname($this->directory));

                return [];
            }

            return [[$slug, $file]];
        }
        if (!$nested) {
            $this->depend($this->sourcePath($slug));
        }
        if (!$nested && !is_file($this->sourcePath($slug))) {
            $problems[] = sprintf('%s lists "%s", which has no Markdown file.', self::MANIFEST, $slug);

            return [];
        }
        if (!$nested && !$this->insideManual($this->sourcePath($slug))) {
            // 1.6: a symbolic link out of the manual is never served.
            $problems[] = sprintf('%s: the file of "%s" resolves outside %s; it is left out.', self::MANIFEST, $slug, $this->directory);

            return [];
        }

        return [[$slug, null]];
    }

    /**
     * @param list<string> $problems
     *
     * @return list<string> real paths, sorted
     */
    private function included(string $pattern, array &$problems): array
    {
        $base = $this->directory . '/' . $pattern;
        // 1.19: a file added to or removed from the folder changes the folder's times.
        $this->dependOnFolders(is_dir($base) ? $base : dirname($base));
        $paths = is_dir($base) ? (glob(rtrim($base, '/') . '/*.md') ?: []) : (glob($base) ?: []);
        $files = [];
        foreach ($paths as $path) {
            $file = $this->externalFile(substr($path, strlen($this->directory) + 1));
            if ($file !== null) {
                $files[] = $file;
            }
        }
        sort($files);
        if ($files === []) {
            $problems[] = sprintf('%s: the include "%s" matches no Markdown file inside %s.', self::MANIFEST, $pattern, dirname($this->directory));
        }

        return array_values(array_unique($files));
    }

    /**
     * 1.19 (ZNR-I2): the folders an `include` reads. A plain folder is stamped itself; with a wildcard in a folder
     * segment (a `*` folder between `../docs/` and `/index.md`), the folder above the first wildcard and every folder each wildcard segment
     * expands to (a folder added or removed at any level changes one of them).
     */
    private function dependOnFolders(string $folder): void
    {
        $prefix   = null;
        $wildcard = false;
        foreach (explode('/', $folder) as $part) {
            $parent = $prefix;
            $prefix = $prefix === null ? $part : $prefix . '/' . $part;
            if (strpbrk($part, '*?[') === false) {
                continue;
            }
            if (!$wildcard) {
                $this->depend((string) $parent);
                $wildcard = true;
            }
            foreach (glob($prefix, GLOB_ONLYDIR) ?: [] as $expanded) {
                $this->depend($expanded);
            }
        }
        if (!$wildcard) {
            $this->depend($folder);
        }
    }

    /** `docs/adr/0001 Use MySQL.md` → `0001-Use-MySQL`. */
    private static function slugFor(string $file): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9-]+/', '-', basename($file, '.md')), '-');
    }

    /**
     * @return list<ManualChapter>
     *
     * @phpstan-impure
     */
    public function visible(bool $admin, ?string $locale = null): array
    {
        return array_values(array_filter($this->all($locale), static fn (ManualChapter $chapter): bool => $admin || !$chapter->adminOnly));
    }

    /**
     * Finds a chapter by slug in the given locale, or null.
     *
     * @phpstan-impure
     */
    public function find(string $slug, ?string $locale = null): ?ManualChapter
    {
        foreach ($this->all($locale) as $chapter) {
            if ($chapter->slug === $slug) {
                return $chapter;
            }
        }

        return null;
    }

    /**
     * The chapters before and after `$chapter` among those the viewer may read.
     *
     * @return array{0: ManualChapter|null, 1: ManualChapter|null}
     */
    public function neighbours(ManualChapter $chapter, bool $admin, ?string $locale = null): array
    {
        $visible = $this->visible($admin, $locale);
        foreach ($visible as $index => $candidate) {
            if ($candidate->slug === $chapter->slug) {
                return [$visible[$index - 1] ?? null, $visible[$index + 1] ?? null];
            }
        }

        return [null, null];
    }

    /**
     * 1.6: the chapters right under `$chapter` that the viewer may read, in manual order.
     *
     * @return list<ManualChapter>
     */
    public function children(ManualChapter $chapter, bool $admin, ?string $locale = null): array
    {
        return array_values(array_filter($this->visible($admin, $locale), static fn (ManualChapter $candidate): bool => $candidate->parent() === $chapter->slug));
    }

    /**
     * 1.6: the chapters above `$chapter`, top-level first (all readable whenever `$chapter` is: a hidden parent hides
     * its children).
     *
     * @return list<ManualChapter>
     */
    public function ancestors(ManualChapter $chapter, ?string $locale = null): array
    {
        $found = [];
        foreach ($chapter->ancestors as $slug) {
            $ancestor = $this->find($slug, $locale);
            if ($ancestor instanceof ManualChapter) {
                $found[] = $ancestor;
            }
        }

        return $found;
    }

    /**
     * Returns the path of a source-language chapter file (1.6: `$folder` = its sub-folder of the manual).
     */
    public function sourcePath(string $slug, string $folder = ''): string
    {
        return $this->directory . '/' . ($folder === '' ? '' : $folder . '/') . $slug . '.md';
    }

    /**
     * Returns the path of a chapter translation file (1.6: in the same sub-folder as its source).
     */
    public function translationPath(string $slug, string $locale, string $folder = ''): string
    {
        return $this->directory . '/' . $locale . '/' . ($folder === '' ? '' : $folder . '/') . $slug . '.md';
    }

    /** First 12 hex digits of the SHA-256 of a source file's content (what a translation records). */
    public static function sourceHash(string $markdown): string
    {
        return substr(hash('sha256', $markdown), 0, 12);
    }

    /** Whether `$locale` reads translations (a configured locale other than the source one). */
    public function translates(?string $locale): bool
    {
        return $locale !== null && $locale !== $this->sourceLocale && in_array($locale, $this->locales, true);
    }

    /**
     * @return array{0: string, 1: string, 2: TranslationState} path, locale of that file, state
     */
    private function resolve(string $slug, ?string $locale, string $folder = ''): array
    {
        $source = $this->sourcePath($slug, $folder);
        if ($locale === null || !$this->translates($locale)) {
            return [$source, $this->sourceLocale, TranslationState::Source];
        }
        $translation = $this->translationPath($slug, $locale, $folder);
        // 1.6: a translation (or locale sub-folder) linked out of the manual is ignored — the source is served.
        if (!is_file($translation) || !$this->insideManual($translation)) {
            return [$source, $this->sourceLocale, TranslationState::Missing];
        }
        $marker = preg_match(self::TRANSLATION_MARKER, (string) file_get_contents($translation), $match) ? $match[1] : null;

        return [
            $translation,
            $locale,
            $marker === self::sourceHash((string) file_get_contents($source)) ? TranslationState::Translated : TranslationState::Outdated,
        ];
    }

    /**
     * 1.2: a manifest `file` (relative to the manual folder, e.g. `../CHANGELOG.md`) must be a Markdown file inside the
     * docs root — the folder that holds the manual — so the manifest cannot publish anything else. Null otherwise.
     */
    private function externalFile(string $file): ?string
    {
        $this->depend($this->directory . '/' . $file);
        $root = realpath(dirname($this->directory));
        $path = realpath($this->directory . '/' . $file);
        if ($root === false || $path === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !str_ends_with($path, '.md') || !is_file($path)) {
            return null;
        }

        return $path;
    }

    /** The folder of `$path` relative to the docs root (`` for a file at the root). */
    private function docsDir(string $path): string
    {
        $root = (string) realpath(dirname($this->directory));

        return trim(substr(dirname($path), strlen($root)), DIRECTORY_SEPARATOR);
    }

    private function title(string $path, string $fallback): string
    {
        $handle = fopen($path, 'r');
        $title  = $fallback;
        while ($handle !== false && false !== ($line = fgets($handle))) {
            // The heading may follow the translation marker.
            if (str_starts_with($line, '# ')) {
                $title = trim(substr($line, 2));

                break;
            }
            if (trim($line) !== '' && !str_starts_with(trim($line), '<!--')) {
                break;
            }
        }
        if ($handle !== false) {
            fclose($handle);
        }

        return $title;
    }
}
