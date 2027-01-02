<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Routing;

use InvalidArgumentException;

/**
 * 1.20 (audit ZVZ-2): a `{name}` placeholder of the `_manual_link_context` route default was filled from the request
 * with a value that does not make a safe prefix (`/organizations/@x`). It comes from the URL, not from the host's
 * configuration, so the manual's routes answer 404 instead of 500 (the Twig functions print the links without a prefix).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class InvalidLinkContextValueException extends InvalidArgumentException
{
}
