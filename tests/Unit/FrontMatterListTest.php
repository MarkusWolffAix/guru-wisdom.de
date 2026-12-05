<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\GuruWisdomService;
use PHPUnit\Framework\TestCase;
use Yiisoft\Aliases\Aliases;

/**
 * Inline lists in the front matter (tags, categories) come out of the parser as clean strings:
 * no quotes, no empty entries. The views and the cache rely on that.
 */
final class FrontMatterListTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/frontmatter-list-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/en', 0777, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/{,en/}*.md', GLOB_BRACE) ?: []);
        rmdir($this->dir . '/en');
        rmdir($this->dir);
    }

    public function testQuotesAndEmptyEntriesAreRemoved(): void
    {
        $data = $this->frontMatter("tags: [\"Om\", 'Klang' , \"Fünf Elemente\", ]\ncategories: [\"spirituality\"]");

        $this->assertSame(['Om', 'Klang', 'Fünf Elemente'], $data['tags']);
        $this->assertSame(['spirituality'], $data['categories']);
    }

    public function testEmptyListIsAnEmptyArray(): void
    {
        $this->assertSame([], $this->frontMatter('tags: []')['tags']);
    }

    public function testPlainValuesStayStrings(): void
    {
        $this->assertSame('false', $this->frontMatter('audio: false')['audio']);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function frontMatter(string $lines): array
    {
        file_put_contents($this->dir . '/Sample.md', "---\ntitle: \"Sample\"\n{$lines}\n---\n# Sample\n");

        return (new GuruWisdomService(new Aliases(['@public/wisdoms' => $this->dir])))->getFrontMatter('Sample', 'de');
    }
}
