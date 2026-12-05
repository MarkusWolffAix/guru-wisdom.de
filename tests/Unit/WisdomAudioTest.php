<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\GuruWisdomService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiisoft\Aliases\Aliases;

/**
 * "audio: false" in the front matter: the page shows no audio player (no spoken audio wanted,
 * e.g. a song via Spotify), and wisdomMediaGate.sh expects neither audio nor reel.
 */
final class WisdomAudioTest extends TestCase
{
    private const WISDOMS_DIR = __DIR__ . '/../../public/wisdoms';

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function frontMatterProvider(): iterable
    {
        yield 'no field' => [[], true];
        yield 'false' => [['audio' => 'false'], false];
        yield 'False with blanks' => [['audio' => ' False '], false];
        yield 'no' => [['audio' => 'no'], false];
        yield 'true' => [['audio' => 'true'], true];
        yield 'list is ignored' => [['audio' => ['false']], true];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('frontMatterProvider')]
    public function testHasAudio(array $data, bool $expected): void
    {
        $this->assertSame($expected, GuruWisdomService::hasAudio($data));
    }

    public function testEnglishPageInheritsTheSwitchFromTheGermanFile(): void
    {
        $service = new GuruWisdomService(new Aliases(['@public/wisdoms' => self::WISDOMS_DIR]));

        foreach (['JumpForMyLove', 'MorningMotivation', 'OmSound'] as $id) {
            $this->assertFalse(GuruWisdomService::hasAudio($service->parseFile($id, 'de')), "de/{$id}");
            $this->assertFalse(GuruWisdomService::hasAudio($service->parseFile($id, 'en')), "en/{$id}");
        }
        $this->assertTrue(GuruWisdomService::hasAudio($service->parseFile('AmberEternity', 'en')));
    }
}
