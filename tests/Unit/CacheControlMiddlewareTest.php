<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Web\Shared\CacheControlMiddleware;
use HttpSoft\Message\Response;
use HttpSoft\Message\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Cloudflare caches pages only for the time this middleware sends (cache rule: use origin header).
 */
final class CacheControlMiddlewareTest extends TestCase
{
    public function testPageIsCacheable(): void
    {
        $response = $this->process(new Response(200));

        $this->assertSame(CacheControlMiddleware::PAGE, $response->getHeaderLine('Cache-Control'));
    }

    public function testHeadIsCacheable(): void
    {
        $response = $this->process(new Response(200), 'HEAD');

        $this->assertSame(CacheControlMiddleware::PAGE, $response->getHeaderLine('Cache-Control'));
    }

    public function testNotFoundIsNotStored(): void
    {
        $response = $this->process(new Response(404));

        $this->assertSame(CacheControlMiddleware::ERROR, $response->getHeaderLine('Cache-Control'));
    }

    public function testServerErrorIsNotStored(): void
    {
        $response = $this->process(new Response(500));

        $this->assertSame(CacheControlMiddleware::ERROR, $response->getHeaderLine('Cache-Control'));
    }

    public function testRedirectGetsNoHeader(): void
    {
        $response = $this->process(new Response(301));

        $this->assertFalse($response->hasHeader('Cache-Control'));
    }

    public function testPostGetsNoHeader(): void
    {
        $response = $this->process(new Response(200), 'POST');

        $this->assertFalse($response->hasHeader('Cache-Control'));
    }

    public function testKeepsHeaderSetByTheAction(): void
    {
        $response = $this->process((new Response(200))->withHeader('Cache-Control', 'public, max-age=3600'));

        $this->assertSame('public, max-age=3600', $response->getHeaderLine('Cache-Control'));
    }

    public function testResponseWithCookieIsNotMadeCacheable(): void
    {
        $response = $this->process((new Response(200))->withHeader('Set-Cookie', 'a=b'));

        $this->assertFalse($response->hasHeader('Cache-Control'));
    }

    public function testDisabledSendsNothing(): void
    {
        $response = $this->process(new Response(200), 'GET', false);

        $this->assertFalse($response->hasHeader('Cache-Control'));
    }

    private function process(ResponseInterface $response, string $method = 'GET', bool $enabled = true): ResponseInterface
    {
        $handler = new class ($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        return (new CacheControlMiddleware($enabled))->process(new ServerRequest([], [], [], [], [], $method), $handler);
    }
}
