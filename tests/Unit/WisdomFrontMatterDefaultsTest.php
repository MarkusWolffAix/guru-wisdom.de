<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\GuruWisdomService;
use PHPUnit\Framework\TestCase;
use Yiisoft\Aliases\Aliases;

/**
 * 'title', 'subtitle' and 'author' are optional in the front matter: without them the H1, the H2 and
 * the default author are used. A value in the front matter overrides the default.
 */
final class WisdomFrontMatterDefaultsTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/wisdom-defaults-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/en', 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (['/en/Sample.md', '/Sample.md'] as $file) {
            if (is_file($this->dir . $file)) {
                unlink($this->dir . $file);
            }
        }
        rmdir($this->dir . '/en');
        rmdir($this->dir);
    }

    public function testMissingFieldsUseHeadingsAndDefaultAuthor(): void
    {
        $this->write('Sample.md', 'description: "Text"', "# Der Titel\n## Der Untertitel\n\nEssay");

        foreach ([$this->service()->getFrontMatter('Sample'), $this->service()->parseFile('Sample')] as $data) {
            $this->assertSame('Der Titel', $data['title']);
            $this->assertSame('Der Untertitel', $data['subtitle']);
            $this->assertSame(GuruWisdomService::DEFAULT_AUTHOR, $data['author']);
        }
    }

    public function testExplicitFieldsOverrideTheDefaults(): void
    {
        $this->write(
            'Sample.md',
            "title: \"Eigener Titel\"\nsubtitle: \"Eigener Untertitel\"\nauthor: \"Gast Autor\"",
            "# Der Titel\n## Der Untertitel\n\nEssay"
        );

        $data = $this->service()->getFrontMatter('Sample');

        $this->assertSame('Eigener Titel', $data['title']);
        $this->assertSame('Eigener Untertitel', $data['subtitle']);
        $this->assertSame('Gast Autor', $data['author']);
    }

    public function testEmptyAuthorUsesTheDefault(): void
    {
        $this->write('Sample.md', 'author: ""', "# Der Titel\n## Der Untertitel");

        $this->assertSame(GuruWisdomService::DEFAULT_AUTHOR, $this->service()->getFrontMatter('Sample')['author']);
    }

    public function testTranslationUsesItsOwnHeadingsAndTheAuthorOfTheGermanFile(): void
    {
        $this->write('Sample.md', "title: \"Eigener Titel\"\nauthor: \"Gast Autor\"", "# Der Titel\n## Der Untertitel");
        $this->write('en/Sample.md', 'description: "Text"', "# The Title\n## The Subtitle");

        $data = $this->service()->getFrontMatter('Sample', 'en');

        $this->assertSame('The Title', $data['title']);
        $this->assertSame('The Subtitle', $data['subtitle']);
        $this->assertSame('Gast Autor', $data['author']);
    }

    private function service(): GuruWisdomService
    {
        return new GuruWisdomService(new Aliases(['@public/wisdoms' => $this->dir]), false);
    }

    private function write(string $file, string $frontMatter, string $body): void
    {
        file_put_contents($this->dir . '/' . $file, "---\n{$frontMatter}\n---\n\n{$body}\n");
    }
}
