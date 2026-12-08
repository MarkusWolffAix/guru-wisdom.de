<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Environment;
use HttpSoft\Message\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Yii\Runner\Http\HttpApplicationRunner;

/**
 * Smoke test of the real application in-process (config, DI, routes, middleware, views), like a request
 * that reaches the app behind NGINX. Runs in CI before the image is built.
 */
final class PagesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Environment::prepare();
    }

    /**
     * @return iterable<string, array{string, int, string, string}>
     */
    public static function pageProvider(): iterable
    {
        yield 'German overview' => ['https://guru-wisdom.de/', 200, 'text/html', 'Archiv der Weisheiten'];
        yield 'English overview' => ['https://guru-wisdom.com/', 200, 'text/html', 'lang="en"'];
        yield 'German wisdom' => ['https://guru-wisdom.de/AmberEternity', 200, 'text/html', '<audio'];
        yield 'English wisdom' => ['https://guru-wisdom.com/AmberEternity', 200, 'text/html', 'media.guru-wisdom.de/audio/en/AmberEternity.mp3'];
        yield 'imprint' => ['https://guru-wisdom.de/imprint', 200, 'text/html', 'Markus Wolff'];
        yield 'privacy' => ['https://guru-wisdom.de/privacy', 200, 'text/html', 'Cloudflare'];
        yield 'old German path' => ['https://guru-wisdom.de/impressum', 301, '', ''];
        yield 'wisdom with trailing line break' => ['https://guru-wisdom.de/AmberEternity%0A', 301, '', ''];
        yield 'unknown wisdom' => ['https://guru-wisdom.de/DoesNotExist', 404, 'text/html', '404'];
        yield 'robots.txt' => ['https://guru-wisdom.de/robots.txt', 200, 'text/plain', 'Sitemap: https://guru-wisdom.de/sitemap.xml'];
        yield 'sitemap' => ['https://guru-wisdom.com/sitemap.xml', 200, 'xml', 'https://guru-wisdom.com/AmberEternity'];
        yield 'reader pixel' => ['https://guru-wisdom.de/hit/AmberEternity', 200, 'image/gif', 'GIF89a'];
    }

    #[DataProvider('pageProvider')]
    public function testPage(string $url, int $status, string $type, string $needle): void
    {
        $response = $this->get($url);

        $this->assertSame($status, $response->getStatusCode(), $url);
        $this->assertStringContainsString($type, $response->getHeaderLine('Content-Type'), $url);
        $this->assertStringContainsString($needle, (string)$response->getBody(), $url);
        $this->assertSame('', $response->getHeaderLine('Set-Cookie'), "{$url} sets a cookie, Cloudflare would not cache it.");
    }

    public function testAudioFalseHidesThePlayer(): void
    {
        $this->assertStringNotContainsString('<audio', (string)$this->get('https://guru-wisdom.de/OmSound')->getBody());
    }

    public function testTrailingLineBreakRedirectsToTheCleanUrl(): void
    {
        $response = $this->get('https://guru-wisdom.com/AmberEternity%0A');

        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('/AmberEternity', $response->getHeaderLine('Location'));
    }

    private function get(string $url): ResponseInterface
    {
        $parts = parse_url($url);
        $request = new ServerRequest(
            serverParams: ['HTTP_HOST' => $parts['host'] ?? '', 'HTTPS' => 'on'],
            method: 'GET',
            uri: $url,
            headers: ['Host' => [$parts['host'] ?? '']],
        );
        $errorHandler = get_error_handler();
        $exceptionHandler = get_exception_handler();
        $runner = new HttpApplicationRunner(rootPath: dirname(__DIR__, 2), environment: Environment::appEnv());
        try {
            $response = $runner->runAndGetResponse($request);
        } finally {
            // the application registers its own handlers; PHPUnit expects them gone after the test
            while (get_error_handler() !== $errorHandler && restore_error_handler()) {
            }
            while (get_exception_handler() !== $exceptionHandler && restore_exception_handler()) {
            }
        }
        $response->getBody()->rewind();

        return $response;
    }
}
