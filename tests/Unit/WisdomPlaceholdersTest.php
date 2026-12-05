<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks the media placeholders in the wisdom texts: [youtube:ID], [spotify:type:ID], [image:file|caption],
 * [video:file] and [html:Name|Title|Height].
 *
 * A placeholder with a typo is not rendered, the reader sees the raw brackets. The German and the English
 * page show the same media, and an embedded HTML page must exist and must not load anything from third
 * parties (it runs without the two-click consent that YouTube and Spotify have).
 */
final class WisdomPlaceholdersTest extends TestCase
{
    private const WISDOMS_DIR = __DIR__ . '/../../public/wisdoms';
    private const HTML_DIR = __DIR__ . '/../../public/html';

    /** What GuruWisdomService::protectPlaceholders() renders, one pattern per kind. */
    private const VALID = [
        'youtube' => '/^\[youtube:[a-zA-Z0-9_-]+\]$/',
        'spotify' => '/^\[spotify:(?:track|album|playlist|artist|episode|show):[a-zA-Z0-9]+\]$/',
        'image' => '/^\[image:[^\|\]]+(?:\|[^\]]+)?\]$/',
        'video' => '/^\[video:[^\]]+\]$/',
        'html' => '/^\[html:[A-Za-z0-9_-]+(?:\|[^\|\]]*)?(?:\|\d{1,4})?\]$/',
    ];

    /** Anything that looks like a placeholder, also with a typo (blank, wrong case, missing bracket). */
    private const CANDIDATE = '/\[\s*(youtube|spotify|image|video|html)\s*:[^\]\n]*\]?/i';

    /**
     * @return iterable<string, array{string}>
     */
    public static function wisdomProvider(): iterable
    {
        foreach (glob(self::WISDOMS_DIR . '/*.md') ?: [] as $file) {
            $id = basename($file, '.md');
            yield $id => [$id];
        }
    }

    #[DataProvider('wisdomProvider')]
    public function testPlaceholdersAreWellFormed(string $id): void
    {
        foreach (['de' => '', 'en' => 'en/'] as $locale => $subDir) {
            $file = self::WISDOMS_DIR . '/' . $subDir . $id . '.md';
            if (!is_file($file)) {
                continue;
            }

            $this->addToAssertionCount(1);
            preg_match_all(self::CANDIDATE, (string)file_get_contents($file), $matches, PREG_SET_ORDER);
            foreach ($matches as [$placeholder, $kind]) {
                $pattern = self::VALID[strtolower($kind)];
                $this->assertMatchesRegularExpression(
                    $pattern,
                    $placeholder,
                    "{$locale}/{$id}: placeholder {$placeholder} is not rendered, the page would show it as text."
                );
            }
        }
    }

    #[DataProvider('wisdomProvider')]
    public function testBothLanguagesShowTheSameMedia(string $id): void
    {
        $english = self::WISDOMS_DIR . '/en/' . $id . '.md';
        if (!is_file($english)) {
            $this->markTestSkipped('No English file (WisdomPairsTest reports that).');
        }

        $this->assertSame(
            self::media((string)file_get_contents(self::WISDOMS_DIR . '/' . $id . '.md')),
            self::media((string)file_get_contents($english)),
            "{$id}: German and English page embed different media (order counts, captions and titles do not)."
        );
    }

    #[DataProvider('wisdomProvider')]
    public function testEmbeddedHtmlPagesExist(string $id): void
    {
        $content = (string)file_get_contents(self::WISDOMS_DIR . '/' . $id . '.md');
        $english = self::WISDOMS_DIR . '/en/' . $id . '.md';
        if (is_file($english)) {
            $content .= (string)file_get_contents($english);
        }

        preg_match_all('/\[html:([A-Za-z0-9_-]+)/', $content, $matches);
        foreach (array_unique($matches[1]) as $name) {
            $this->assertFileExists(self::HTML_DIR . '/' . $name . '.html', "{$id} embeds [html:{$name}], but public/html/{$name}.html is missing.");
        }
        $this->addToAssertionCount(1);
    }

    public function testHtmlPagesLoadNothingFromThirdParties(): void
    {
        $files = glob(self::HTML_DIR . '/*.{html,js,css}', GLOB_BRACE) ?: [];
        $external = '/(?:\b(?:src|href|action|poster|data)\s*=\s*["\']?|url\(\s*["\']?|@import\s+["\']|\bimport\b[^;\n]*?\bfrom\s*["\']|\bimport\s*\(\s*["\']|\bfetch\s*\(\s*["\']|new\s+(?:WebSocket|EventSource|Worker)\s*\(\s*["\'])(?:https?:)?\/\//i';

        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression(
                $external,
                (string)file_get_contents($file),
                'public/html/' . basename($file) . ' loads something from another server. Pages embedded with [html:...] must ship everything themselves.'
            );
        }
        $this->addToAssertionCount(1);
    }

    /**
     * Kind and target of every placeholder, without captions and titles (they are translated).
     *
     * @return list<string>
     */
    private static function media(string $markdown): array
    {
        preg_match_all(self::CANDIDATE, $markdown, $matches);

        return array_map(
            static fn (string $placeholder): string => (string)preg_replace('/\|.*$/', '', rtrim($placeholder, ']')),
            $matches[0]
        );
    }
}
