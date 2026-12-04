<?php

declare(strict_types=1);

namespace App\Web\Shared;

use App\Environment;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Tells Cloudflare and browsers how long a page may be cached.
 *
 * The Cloudflare cache rule for guru-wisdom.de and guru-wisdom.com uses
 * "Edge TTL: use cache-control header if present, bypass cache if not", so these values decide.
 * The free plan does not allow an edge TTL below 2 hours in the dashboard, but it honours shorter
 * values sent by the origin.
 *
 * - 200 on GET/HEAD: 10 minutes at Cloudflare (s-maxage), 5 minutes in the browser (max-age).
 *   A new or scheduled wisdom therefore shows up at most about 10 minutes late.
 * - Errors (404 etc.): no-store, so a page that did not exist yet is not stuck in the cache.
 * - Anything else (redirects, POST): no header, Cloudflare bypasses the cache.
 * - A header set by the action (sitemap.xml, robots.txt) or a response with Set-Cookie is left alone.
 * - Off in the dev environment, so local edits show up at once.
 */
final class CacheControlMiddleware implements MiddlewareInterface
{
    public const PAGE = 'public, max-age=300, s-maxage=600';
    public const ERROR = 'no-store';

    private bool $enabled;

    public function __construct(?bool $enabled = null)
    {
        $this->enabled = $enabled ?? !Environment::isDev();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if (!$this->enabled || $response->hasHeader('Cache-Control') || $response->hasHeader('Set-Cookie')) {
            return $response;
        }

        $status = $response->getStatusCode();
        if ($status >= 400) {
            return $response->withHeader('Cache-Control', self::ERROR);
        }

        if ($status === 200 && in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $response->withHeader('Cache-Control', self::PAGE);
        }

        return $response;
    }
}
