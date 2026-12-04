<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Web\Hit\Action;
use App\Web\Shared\CacheControlMiddleware;
use HttpSoft\Message\ResponseFactory;
use HttpSoft\Message\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The reader pixel must be a valid image and must never be cached, otherwise Cloudflare would answer it
 * and the server would not see the reader.
 */
final class HitActionTest extends TestCase
{
    public function testReturnsTransparentGif(): void
    {
        $response = $this->handle();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('image/gif', $response->getHeaderLine('Content-Type'));
        $body = (string) $response->getBody();
        $this->assertSame(43, strlen($body));
        $this->assertStringStartsWith('GIF89a', $body);
        $this->assertNotFalse(getimagesizefromstring($body));
    }

    public function testIsNeverCached(): void
    {
        $this->assertSame('no-store', $this->handle()->getHeaderLine('Cache-Control'));
    }

    public function testCacheMiddlewareKeepsNoStore(): void
    {
        $action = new Action(new ResponseFactory());
        $handler = new class ($action) implements RequestHandlerInterface {
            public function __construct(private Action $action)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->action->handle($request);
            }
        };

        $response = (new CacheControlMiddleware(true))->process(new ServerRequest(), $handler);

        $this->assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    public function testRouteIsRegisteredBeforeTheWisdomCatchAll(): void
    {
        $routes = require dirname(__DIR__, 2) . '/config/common/routes.php';
        $patterns = array_map(static fn ($route): string => $route->getData('pattern'), $routes);

        $hit = array_search('/hit/{id:\w+}', $patterns, true);
        $catchAll = array_search('/{id:[\w-]+}', $patterns, true);

        $this->assertIsInt($hit);
        $this->assertIsInt($catchAll);
        $this->assertLessThan($catchAll, $hit);
    }

    private function handle(): ResponseInterface
    {
        return (new Action(new ResponseFactory()))->handle(new ServerRequest([], [], [], [], [], 'GET', '/hit/DivineClockMirror'));
    }
}
