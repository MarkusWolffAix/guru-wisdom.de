<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Web\Shared\LanguageSwitchHolder;
use App\Web\Shared\LocaleMiddleware;
use HttpSoft\Message\Response;
use HttpSoft\Message\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Aliases\Aliases;
use Yiisoft\Translator\Translator;

/**
 * The host decides the language (guru-wisdom.de = de, guru-wisdom.com = en), ?lang= only where
 * it is switched on (dev and test), and the translator, the request and the DE | EN switch
 * all get the same locale.
 */
final class LocaleMiddlewareTest extends TestCase
{
    private const DOMAINS = [
        'localhost' => 'de',
        'en.localhost' => 'en',
        'guru-wisdom.de' => 'de',
        'www.guru-wisdom.de' => 'de',
        'guru-wisdom.com' => 'en',
        'www.guru-wisdom.com' => 'en',
    ];

    private string $dir;
    private Translator $translator;
    private LanguageSwitchHolder $switch;
    private ?ServerRequestInterface $handled = null;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/locale-mw-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/en', 0777, true);
        file_put_contents($this->dir . '/Both.md', "---\n---\n");
        file_put_contents($this->dir . '/en/Both.md', "---\n---\n");

        $this->translator = new Translator('xx');
        $this->switch = new LanguageSwitchHolder();
        $this->handled = null;
    }

    protected function tearDown(): void
    {
        unlink($this->dir . '/en/Both.md');
        unlink($this->dir . '/Both.md');
        rmdir($this->dir . '/en');
        rmdir($this->dir);
    }

    /** @param array<string, mixed> $multilingual */
    private function request(string $url, array $multilingual = []): void
    {
        $multilingual += [
            'default_locale' => 'de',
            'locales' => ['available' => ['de', 'en']],
            'allow_query_override' => false,
            'enable_lang_support_button' => true,
            'domain_to_locale' => self::DOMAINS,
            'domain_switch_map' => [
                'guru-wisdom.de' => 'guru-wisdom.com',
                'guru-wisdom.com' => 'guru-wisdom.de',
            ],
        ];
        $this->process($url, ['multilingual' => $multilingual]);
    }

    /** @param array<string, mixed> $params */
    private function process(string $url, array $params): void
    {
        $middleware = new LocaleMiddleware(
            $this->translator,
            $params,
            $this->switch,
            new Aliases(['@public/wisdoms' => $this->dir]),
        );

        $handler = new class ($this) implements RequestHandlerInterface {
            public function __construct(private LocaleMiddlewareTest $test)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->test->capture($request);
                return new Response();
            }
        };

        $middleware->process(new ServerRequest(uri: $url, queryParams: self::query($url)), $handler);
    }

    /** @return array<string, string> */
    private static function query(string $url): array
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        /** @var array<string, string> $query */
        return $query;
    }

    public function capture(ServerRequestInterface $request): void
    {
        $this->handled = $request;
    }

    private function locale(): mixed
    {
        $this->assertNotNull($this->handled, 'The middleware must pass the request on.');
        return $this->handled->getAttribute('current_locale');
    }

    public function testGermanDomainGivesGerman(): void
    {
        $this->request('https://guru-wisdom.de/Both');

        $this->assertSame('de', $this->locale());
        $this->assertSame('de', $this->translator->getLocale());
    }

    public function testEnglishDomainGivesEnglish(): void
    {
        $this->request('https://www.guru-wisdom.com/Both');

        $this->assertSame('en', $this->locale());
        $this->assertSame('en', $this->translator->getLocale());
    }

    public function testPortIsIgnored(): void
    {
        $this->request('http://en.localhost:8080/Both');

        $this->assertSame('en', $this->locale());
    }

    public function testUnknownHostFallsBackToTheDefaultLocale(): void
    {
        $this->request('https://example.org/Both');

        $this->assertSame('de', $this->locale());
    }

    public function testQueryParameterIsIgnoredWhenNotEnabled(): void
    {
        $this->request('https://guru-wisdom.de/Both?lang=en');

        $this->assertSame('de', $this->locale());
    }

    public function testQueryParameterOverridesTheHostWhenEnabled(): void
    {
        $this->request('http://localhost/Both?lang=en', ['allow_query_override' => true]);

        $this->assertSame('en', $this->locale());
        $this->assertSame('en', $this->translator->getLocale());
    }

    public function testUnknownLanguageInTheQueryIsIgnored(): void
    {
        $this->request('http://localhost/Both?lang=fr', ['allow_query_override' => true]);

        $this->assertSame('de', $this->locale());
    }

    public function testMissingConfigurationFallsBackToGerman(): void
    {
        $this->process('https://guru-wisdom.com/', []);

        $this->assertSame('de', $this->locale());
    }

    public function testLanguageSupportButtonFlagIsPassedOn(): void
    {
        $this->request('https://guru-wisdom.de/', ['enable_lang_support_button' => false]);

        $this->assertNotNull($this->handled);
        $this->assertFalse($this->handled->getAttribute('enable_lang_support_button'));
    }

    public function testLanguageSwitchPointsToThePartnerDomain(): void
    {
        $this->request('https://guru-wisdom.de/Both');

        $switch = $this->switch->get();
        $this->assertIsArray($switch);
        $this->assertSame('de', $switch['current']);
        $this->assertSame('en', $switch['target']);
        $this->assertSame('https://guru-wisdom.com/Both', $switch['url']);
    }
}
