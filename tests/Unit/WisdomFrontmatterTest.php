<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\GuruWisdomService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiisoft\Aliases\Aliases;

/**
 * Checks the front matter of every wisdom the way the application reads it.
 *
 * The German file is the base. A translation only has to contain what differs, so the checks run
 * on the merged front matter (GuruWisdomService::getFrontMatter), not on the raw file.
 */
final class WisdomFrontmatterTest extends TestCase
{
    private const WISDOMS_DIR = __DIR__ . '/../../public/wisdoms';

    private const LOCALE_DIRS = [
        'de' => self::WISDOMS_DIR,
        'en' => self::WISDOMS_DIR . '/en',
    ];

    /**
     * One test case per file and language, named like "en/NatureOfZero".
     *
     * @return iterable<string, array{string, string}>
     */
    public static function wisdomProvider(): iterable
    {
        foreach (self::LOCALE_DIRS as $locale => $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            foreach (glob($dir . '/*.md') ?: [] as $file) {
                $id = basename($file, '.md');
                yield $locale . '/' . $id => [$locale, $id];
            }
        }
    }

    #[DataProvider('wisdomProvider')]
    public function testFrontmatterStructure(string $locale, string $id): void
    {
        $label = $locale . '/' . $id;
        $file = self::LOCALE_DIRS[$locale] . '/' . $id . '.md';

        $this->assertTrue(
            (new GuruWisdomService(new Aliases(['@public/wisdoms' => self::WISDOMS_DIR])))->isValidId($id),
            "The file name of {$label} contains characters that are not allowed in an ID."
        );

        $content = (string)file_get_contents($file);
        $this->assertSame(
            1,
            preg_match('/\A(?:\xEF\xBB\xBF)?---[ \t]*\R(.*?)\R---[ \t]*(?:\R|\z)/s', $content, $matches),
            "{$label} does not start with a front matter block."
        );

        // The ID is the file name. A front matter 'id' is not needed; if present it must not deviate.
        if (preg_match('/^id:[ \t]*(.*)$/m', $matches[1], $idMatch)) {
            $this->assertSame(
                $id,
                trim($idMatch[1], " \t\"'"),
                "The front matter 'id' of {$label} differs from the file name. Remove the 'id' line."
            );
        }

        $service = new GuruWisdomService(new Aliases(['@public/wisdoms' => self::WISDOMS_DIR]));
        $data = $service->getFrontMatter($id, $locale);

        foreach (['title', 'subtitle', 'description', 'date', 'author', 'tags', 'categories'] as $key) {
            $this->assertArrayHasKey($key, $data, "Missing '{$key}' in {$label}.");
            $this->assertNotEmpty($data[$key], "'{$key}' is empty in {$label}.");
        }

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}$/',
            (string)$data['date'],
            "'date' of {$label} must have the form YYYY-MM-DD (with leading zeros)."
        );
        [$year, $month, $day] = array_map('intval', explode('-', (string)$data['date']));
        $this->assertTrue(checkdate($month, $day, $year), "'date' of {$label} is not a valid date.");

        // 'author' may be left out (default) or name someone else, but a different spelling of the default is a mistake
        $this->assertIsString($data['author'], "'author' of {$label} must be a plain text.");
        if (stripos($data['author'], 'Markus Wolff') !== false) {
            // The second value is the former standard, still written in the older wisdoms
            $this->assertContains(
                $data['author'],
                [GuruWisdomService::DEFAULT_AUTHOR, 'Markus Wolff guru-wisdom.de'],
                "The author of {$label} deviates from the standard. Remove the 'author' line."
            );
        }

        foreach (['tags', 'categories'] as $listKey) {
            $this->assertIsArray($data[$listKey], "'{$listKey}' of {$label} must be a list, e.g. [\"A\", \"B\"].");
            foreach ($data[$listKey] as $item) {
                $this->assertIsString($item);
                $this->assertDoesNotMatchRegularExpression('/"|^\'|\'$/', $item, "The parser left a quote in '{$listKey}' of {$label}.");
            }
            // The raw line (the parser drops the quotes): every entry quoted, no quote or comma missing
            if (preg_match('/^' . $listKey . ':[ \t]*(.*)$/m', $matches[1], $rawMatch)) {
                $this->assertMatchesRegularExpression(
                    '/^\[\s*"[^"]+"(?:\s*,\s*"[^"]+")*\s*\]$/',
                    trim($rawMatch[1]),
                    "'{$listKey}' of {$label} is not a list of quoted strings like [\"A\", \"B\"] (missing quote or comma?)."
                );
            }
        }

        // Categories: 1 or 2 keys from resources/messages (docs/SkillGuruWisdom.md), otherwise the page shows a raw key
        $categories = $data['categories'];
        $this->assertLessThanOrEqual(2, count($categories), "{$label} has more than 2 categories.");
        foreach ($categories as $category) {
            $this->assertContains(
                $category,
                self::categoryKeys(),
                "Unknown category '{$category}' in {$label}. Allowed: " . implode(', ', self::categoryKeys())
            );
        }
        $this->assertSame(
            count($categories),
            count(array_unique($categories)),
            "{$label} lists a category twice."
        );

        // Optional switches: "audio: false" = no audio player (see WisdomAudioTest),
        // "speech: false" = no read aloud button (see WisdomSpeechTest)
        foreach (['audio', 'speech'] as $switch) {
            if (array_key_exists($switch, $data)) {
                $this->assertSame('false', $data[$switch], "'{$switch}' in {$label} may only be false (leave it out otherwise).");
            }
        }

        // Optional: the Gemini chat the wisdom comes from; English inherits it. Added later, so it may be missing.
        if (array_key_exists('source', $data)) {
            $this->assertIsString($data['source'], "'source' of {$label} must be a single line of text.");
            $this->assertMatchesRegularExpression(
                '~\A(?:markus\.wolff|mwolff77) - https://gemini\.google\.com/app/[0-9a-f]+\z~',
                $data['source'],
                "'source' of {$label} must look like: mwolff77 - https://gemini.google.com/app/<chat id>"
            );
        }

        // Tags: unified tags plus specific keywords (2 to 4 each per docs/SkillGuruWisdom.md, some older ones have more)
        $this->assertGreaterThanOrEqual(2, count($data['tags']), "{$label} needs at least 2 tags.");
        $this->assertLessThanOrEqual(10, count($data['tags']), "{$label} has more than 10 tags.");
    }

    /**
     * @return list<string> The category keys the application can show (German messages, CategoryMessagesTest keeps English in line).
     */
    private static function categoryKeys(): array
    {
        /** @var array<string, string> $messages */
        $messages = require __DIR__ . '/../../resources/messages/de/categories.php';

        return array_keys($messages);
    }
}
