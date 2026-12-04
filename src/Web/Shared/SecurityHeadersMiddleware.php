<?php

declare(strict_types=1);

namespace App\Web\Shared;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Security headers the NGINX proxies do not set.
 * HSTS, X-Frame-Options and X-Content-Type-Options come from NGINX (proxy10, proxy110).
 *
 * The CSP is report-only for now: browsers log violations in the console but block nothing.
 * Switch the header name to Content-Security-Policy once the console stays clean.
 */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public const CONTENT_SECURITY_POLICY = "default-src 'self'; "
        . "img-src 'self' https://media.guru-wisdom.de data:; "
        . "media-src 'self' https://media.guru-wisdom.de; "
        . "connect-src 'self' https://media.guru-wisdom.de; "
        . "script-src 'self' 'unsafe-inline'; "
        . "style-src 'self' 'unsafe-inline'; "
        . "font-src 'self'; "
        . "frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com https://open.spotify.com; "
        . "object-src 'none'; "
        . "base-uri 'self'; "
        . "form-action 'self'; "
        . "frame-ancestors 'self'";

    private const HEADERS = [
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        'Content-Security-Policy-Report-Only' => self::CONTENT_SECURITY_POLICY,
    ];

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        foreach (self::HEADERS as $name => $value) {
            if (!$response->hasHeader($name)) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }
}
