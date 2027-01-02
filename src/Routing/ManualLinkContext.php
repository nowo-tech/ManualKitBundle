<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Routing;

use InvalidArgumentException;

use function preg_match;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * 1.20: the link context of a page — the path prefix a host mounts the manual under for one section of the
 * application (`/customers`, `/organizations/0190c2a4-…`). Every link the bundle prints for that page (chapters,
 * images, the index, redirects) carries the prefix, and the renderer keeps one cache entry per context: a chapter
 * rendered under one prefix is never served under another, and a prefix holding a tenant segment never shares an
 * entry with another tenant. No context (null everywhere) is the 1.19 behaviour, cache keys included.
 *
 * Built per request by {@see ManualLinkContextResolverInterface}, never kept in a service (FrankenPHP worker mode).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ManualLinkContext
{
    /** The longest prefix accepted (a section plus an organization UUID fits many times over). */
    public const int MAX_LENGTH = 200;

    /**
     * One to eight path segments, each starting with a letter or digit (no `.` / `..` segment, no `//`, no trailing
     * slash, no percent-encoding, query, fragment or scheme): a prefix that can only add path segments.
     */
    public const string PATTERN = '#\A(?:/[A-Za-z0-9][A-Za-z0-9_.~-]{0,63}){1,8}\z#';

    /**
     * @param string $prefix the path prefix (`/customers`, `/organizations/{uuid}`), validated
     *
     * @throws InvalidArgumentException when the prefix is too long or not a safe path prefix
     */
    public function __construct(
        public string $prefix,
    ) {
        if (strlen($prefix) > self::MAX_LENGTH || preg_match(self::PATTERN, $prefix) !== 1) {
            throw new InvalidArgumentException(sprintf('The manual link context must be a path prefix of at most %d characters (%s), such as "/customers".', self::MAX_LENGTH, self::PATTERN));
        }
    }

    /**
     * The part of the rendering cache key this context adds.
     */
    public function key(): string
    {
        return 'links=' . $this->prefix;
    }

    /**
     * A URL the router generated (absolute path, after `$baseUrl`) moved under the prefix: `/manual/x` →
     * `/customers/manual/x`. A URL that already starts with the prefix (a host router that follows the section on its
     * own) or that is not a path of this application (an absolute URL) is returned as it is.
     */
    public function apply(string $url, string $baseUrl = ''): string
    {
        if (!str_starts_with($url, $baseUrl . '/')) {
            return $url;
        }
        $path = substr($url, strlen($baseUrl));
        if ($path === $this->prefix || str_starts_with($path, $this->prefix . '/') || str_starts_with($path, $this->prefix . '?') || str_starts_with($path, $this->prefix . '#')) {
            return $url;
        }

        return $baseUrl . $this->prefix . $path;
    }
}
