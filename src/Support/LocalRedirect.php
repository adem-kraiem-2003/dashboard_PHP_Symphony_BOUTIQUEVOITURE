<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HttpFoundation\Request;

/**
 * "Back to the page the button was on", without ever following an address that a visitor could choose.
 * The address comes from the Referer header of the browser, and is accepted only when it is a page of this
 * very site: its path (and query) is returned, never the whole address, so no other site can be reached.
 */
final class LocalRedirect
{
    /**
     * The path of the page the request came from, or null (no Referer, or a page of another site).
     */
    public static function backPath(Request $request): ?string
    {
        $referer = $request->headers->get('referer');
        if (null === $referer || '' === $referer) {
            return null;
        }

        $parts = parse_url($referer);
        if (false === $parts || ($parts['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
