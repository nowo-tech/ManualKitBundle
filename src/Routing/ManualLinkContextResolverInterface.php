<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Routing;

use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Request;

/**
 * 1.20 port: the link context of a request ({@see ManualLinkContext}), or null for none (the 1.19 links and cache
 * keys). The default, {@see RequestAttributeLinkContextResolver}, reads the `_manual_link_context` request attribute
 * (a route default); alias this interface to your own service to compute it otherwise. It is called per request and
 * must keep no state between calls (FrankenPHP worker mode). A context that holds a tenant or organization segment must
 * hold the one of the request, so two tenants never share a rendering.
 */
interface ManualLinkContextResolverInterface
{
    /**
     * The link context of the request, or null.
     *
     * @throws InvalidArgumentException when the request asks for a context that is not a safe path prefix
     */
    public function linkContext(Request $request): ?ManualLinkContext;
}
