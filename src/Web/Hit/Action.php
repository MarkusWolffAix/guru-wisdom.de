<?php

declare(strict_types=1);

namespace App\Web\Hit;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * GET /hit/{id} - counts a reader of a wisdom page.
 *
 * Every wisdom page embeds this address as an invisible 1x1 image. Cloudflare serves the pages
 * from its cache, so the page request itself mostly does not reach the server; this request does
 * (no-store). Nothing is read from or stored in the browser (no JavaScript, no cookie), the
 * request only shows up in the NGINX access log, where the stats report on proxy110 picks it up
 * as "readers". Most bots do not load images, so these lines are mostly real people.
 */
final class Action implements RequestHandlerInterface
{
    /** Transparent 1x1 GIF (43 bytes). */
    public const PIXEL = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff\x21\xf9\x04\x01\x00\x00\x00\x00\x2c\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00\x3b";

    public function __construct(private readonly ResponseFactoryInterface $responseFactory)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $response = $this->responseFactory->createResponse(200)
            ->withHeader('Content-Type', 'image/gif')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex');
        $response->getBody()->write(self::PIXEL);

        return $response;
    }
}
