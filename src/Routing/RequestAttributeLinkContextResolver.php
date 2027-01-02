<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Routing;

use InvalidArgumentException;
use Override;
use Symfony\Component\HttpFoundation\Request;

use function is_int;
use function is_string;
use function preg_replace_callback;
use function sprintf;

/**
 * 1.20: the default {@see ManualLinkContextResolverInterface} — the `_manual_link_context` request attribute, usually a
 * default of a second import of the manual routes (`defaults: { _manual_link_context: /customers }`). `{name}`
 * placeholders are filled from the request's own route attributes, so a section of one organization names it
 * (`/organizations/{organizationUuid}`): the tenant of the request, never one kept from another request. Absent or
 * empty: no context. A value that is not a string, a placeholder without a string (or integer) attribute, or a result
 * that is not a safe prefix is refused ({@see ManualLinkContext}); when a filled placeholder made it unsafe, with
 * {@see InvalidLinkContextValueException} (the bundle answers 404). Give every placeholder a route requirement at
 * least as strict as {@see ManualLinkContext::PATTERN}. Stateless.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class RequestAttributeLinkContextResolver implements ManualLinkContextResolverInterface
{
    /** The request attribute (route default) that holds the prefix. */
    public const string ATTRIBUTE = '_manual_link_context';

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function linkContext(Request $request): ?ManualLinkContext
    {
        $value = $request->attributes->get(self::ATTRIBUTE);
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('The "%s" request attribute must be a string.', self::ATTRIBUTE));
        }
        $filled = false;
        $prefix = (string) preg_replace_callback('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', static function (array $match) use ($request, &$filled): string {
            $filled    = true;
            $attribute = $request->attributes->get($match[1]);
            if (is_int($attribute)) {
                return (string) $attribute;
            }
            if (!is_string($attribute) || $attribute === '') {
                throw new InvalidArgumentException(sprintf('The "%s" request attribute names "{%s}", which the request does not hold as a string.', self::ATTRIBUTE, $match[1]));
            }

            return $attribute;
        }, $value);

        try {
            return new ManualLinkContext($prefix);
        } catch (InvalidArgumentException $e) {
            // ZVZ-2: a value from the URL that makes no safe prefix is the request's fault (404), a static one the host's.
            throw $filled ? new InvalidLinkContextValueException($e->getMessage(), 0, $e) : $e;
        }
    }
}
