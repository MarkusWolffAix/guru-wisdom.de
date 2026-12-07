<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\GuruWisdomService;
use App\Service\WisdomCacheService;
use PHPUnit\Framework\TestCase;
use Yiisoft\Aliases\Aliases;
use Yiisoft\Cache\ArrayCache;
use Yiisoft\Cache\Cache;

/**
 * The wisdom index behind the overview, the navigation arrows and the sitemap:
 * sorted newest first, cached per language, rebuilt as soon as a file changes.
 */
final class WisdomCacheServiceTest extends TestCase
{
    private string $dir;
    private WisdomCacheService $service;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/wisdom_cache_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/en', 0777, true);

        // Dates without leading zeros on purpose: "2026-11-7" must sort before "2026-11-10"
        $this->write('Oldest', '2026-11-1');
        $this->write('Middle', '2026-11-7');
        $this->write('Newest', '2026-11-10');
        $this->write('Newest', null, 'en', 'Newest en');

        $this->service = $this->service();
    }

    protected function tearDown(): void
    {
        foreach ([$this->dir . '/en', $this->dir] as $dir) {
            foreach (glob($dir . '/*.md') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    private function service(): WisdomCacheService
    {
        $aliases = new Aliases(['@public/wisdoms' => $this->dir]);
        return new WisdomCacheService(new Cache(new ArrayCache()), new GuruWisdomService($aliases, false));
    }

    private function write(string $id, ?string $date, string $locale = 'de', ?string $title = null): void
    {
        $path = $this->dir . ($locale === 'en' ? '/en/' : '/') . $id . '.md';
        $front = 'title: "' . ($title ?? $id) . '"' . "\n" . ($date !== null ? "date: $date\n" : '');
        file_put_contents($path, "---\n" . $front . "---\n\n# " . ($title ?? $id) . "\n");
    }

    /** @return list<string> */
    private function slugs(string $locale = 'de'): array
    {
        return array_column($this->service->getSortedWisdoms($locale), 'slug');
    }

    public function testWisdomsAreSortedNewestFirstByDateNotByString(): void
    {
        $this->assertSame(['Newest', 'Middle', 'Oldest'], $this->slugs());
    }

    public function testIndexHoldsTheFieldsOfTheOverview(): void
    {
        $first = $this->service->getSortedWisdoms()[0];

        $this->assertSame('Newest', $first['title']);
        $this->assertSame('2026-11-10', $first['date']);
        $this->assertSame([], $first['tags']);
        $this->assertSame([], $first['categories']);
        $this->assertFalse($first['draft']);
    }

    public function testEnglishIndexUsesTheEnglishFiles(): void
    {
        $wisdoms = $this->service->getSortedWisdoms('en');

        $this->assertSame(['Newest'], array_column($wisdoms, 'slug'));
        $this->assertSame('Newest en', $wisdoms[0]['title']);
        // The English file has no date of its own and inherits the German one
        $this->assertSame('2026-11-10', $wisdoms[0]['date']);
    }

    public function testNewFileAppearsWithoutClearingTheCache(): void
    {
        $this->assertCount(3, $this->slugs());

        $this->write('Brandnew', '2026-11-20');

        $this->assertSame('Brandnew', $this->slugs()[0]);
    }

    public function testEditedFileIsReadAgain(): void
    {
        $this->slugs();
        // New content and a newer modification time give a new content stamp, so a new cache key
        $this->write('Oldest', '2026-12-01', 'de', 'Oldest but edited');
        touch($this->dir . '/Oldest.md', time() + 10);

        $first = $this->service->getSortedWisdoms()[0];
        $this->assertSame('Oldest', $first['slug']);
        $this->assertSame('Oldest but edited', $first['title']);
    }

    public function testMissingDateFallsBackToTheFileDate(): void
    {
        $this->write('Undated', null);
        touch($this->dir . '/Undated.md', (int)strtotime('2026-11-05 12:00'));

        $this->assertSame(['Newest', 'Middle', 'Undated', 'Oldest'], $this->slugs());
    }

    public function testLanguageWithoutFilesThrows(): void
    {
        $empty = sys_get_temp_dir() . '/wisdom_cache_empty_' . bin2hex(random_bytes(4));
        mkdir($empty);
        try {
            $service = new WisdomCacheService(
                new Cache(new ArrayCache()),
                new GuruWisdomService(new Aliases(['@public/wisdoms' => $empty]), false)
            );
            $this->expectException(\RuntimeException::class);
            $service->getSortedWisdoms();
        } finally {
            rmdir($empty);
        }
    }

    public function testNeighboursOfAWisdomInTheMiddle(): void
    {
        $neighbors = $this->service->getNeighbors('Middle');

        $this->assertSame('Newest', $neighbors['newer']['slug'] ?? null);
        $this->assertSame('Oldest', $neighbors['older']['slug'] ?? null);
    }

    public function testNeighboursWrapAroundAtBothEnds(): void
    {
        $newest = $this->service->getNeighbors('Newest');
        $oldest = $this->service->getNeighbors('Oldest');

        $this->assertSame('Oldest', $newest['newer']['slug'] ?? null);
        $this->assertSame('Middle', $newest['older']['slug'] ?? null);
        $this->assertSame('Middle', $oldest['newer']['slug'] ?? null);
        $this->assertSame('Newest', $oldest['older']['slug'] ?? null);
    }

    public function testUnknownIdHasNoNeighbours(): void
    {
        $this->assertSame(['newer' => null, 'older' => null], $this->service->getNeighbors('Unknown'));
    }

    public function testSingleWisdomHasNoNeighbours(): void
    {
        // English has only one wisdom: the arrows would point to the page itself
        $this->assertSame(['newer' => null, 'older' => null], $this->service->getNeighbors('Newest', 'en'));
    }

    public function testLatestWisdomIsTheNewest(): void
    {
        $this->assertSame('Newest', $this->service->getLatestWisdom()['slug'] ?? null);
    }

    public function testClearCacheKeepsTheIndexCorrect(): void
    {
        $before = $this->slugs();

        $this->service->clearCache();
        $this->service->clearCache('en');

        $this->assertSame($before, $this->slugs());
    }
}
