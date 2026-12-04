<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Web\Shared\SecurityHeadersMiddleware;
use HttpSoft\Message\Response;
use HttpSoft\Message\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Every response gets the security headers NGINX does not set, and no page starts a session.
 */
final class SecurityHeadersMiddlewareTest extends TestCase
{
    public function testAddsHeaders(): void
    {
        $response = $this->process(new Response(200));

        $this->assertSame('strict-origin-when-cross-origin', $response->getHeaderLine('Referrer-Policy'));
        $this->assertStringContainsString('camera=()', $response->getHeaderLine('Permissions-Policy'));
        $this->assertSame(
            SecurityHeadersMiddleware::CONTENT_SECURITY_POLICY,
            $response->getHeaderLine('Content-Security-Policy-Report-Only'),
        );
    }

    public function testAddsHeadersToErrorResponses(): void
    {
        $response = $this->process(new Response(404));

        $this->assertTrue($response->hasHeader('Referrer-Policy'));
    }

    public function testKeepsHeaderSetByTheAction(): void
    {
        $response = $this->process((new Response(200))->withHeader('Referrer-Policy', 'no-referrer'));

        $this->assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
    }

    public function testNoSessionOrCsrfMiddleware(): void
    {
        $config = (string)file_get_contents(dirname(__DIR__, 2) . '/config/web/di/application.php');

        // A session cookie on every page stops Cloudflare from caching the HTML.
        $this->assertStringNotContainsString('SessionMiddleware::class', $config);
        $this->assertStringNotContainsString('CsrfTokenMiddleware::class', $config);
    }

    private function process(ResponseInterface $response): ResponseInterface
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

        return (new SecurityHeadersMiddleware())->process(new ServerRequest(), $handler);
    }
}
