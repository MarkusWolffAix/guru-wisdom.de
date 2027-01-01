<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\GuruWisdomService;
use App\Service\SpeechAvailabilityService;
use PHPUnit\Framework\TestCase;
use Yiisoft\Aliases\Aliases;
use Yiisoft\Cache\ArrayCache;
use Yiisoft\Cache\Cache;

/**
 * Read aloud button: HTML, place in the text and the cached check for the recording.
 */
final class WisdomSpeechTest extends TestCase
{
    /** Nothing listens on this port, so a real request fails at once. */
    private const UNREACHABLE = 'http://127.0.0.1:1/audio/speech/Any.m4a';

    private function service(): GuruWisdomService
    {
        return new GuruWisdomService(new Aliases(['@public' => sys_get_temp_dir()]), false);
    }

    public function testButtonUsesTheRecordingOfTheLanguage(): void
    {
        $de = $this->service()->getSpeechButtonHtml('ButterAlchemy');
        $en = $this->service()->getSpeechButtonHtml('ButterAlchemy', 'en');

        $this->assertStringContainsString('https://media.guru-wisdom.de/audio/speech/ButterAlchemy.m4a', $de);
        $this->assertStringContainsString('aria-label="Text von einer KI-Stimme vorlesen lassen"', $de);
        $this->assertStringContainsString('https://media.guru-wisdom.de/audio/speech/en/ButterAlchemy.m4a', $en);
        $this->assertStringContainsString('aria-label="Have the text read aloud by an AI voice"', $en);
    }

    public function testTooltipNamesTheAiVoice(): void
    {
        $this->assertMatchesRegularExpression('~class="speech-tip"[^>]*>[^<]*KI-Stimme~', $this->service()->getSpeechButtonHtml('ButterAlchemy'));
        $this->assertMatchesRegularExpression('~class="speech-tip"[^>]*>[^<]*AI voice~', $this->service()->getSpeechButtonHtml('ButterAlchemy', 'en'));
    }

    public function testBarNamesTheAiVoice(): void
    {
        $this->assertStringContainsString('KI-Stimme', $this->service()->getSpeechBarHtml());
        $this->assertStringContainsString('AI voice', $this->service()->getSpeechBarHtml('en'));
    }

    public function testButtonIsAddedToTheFirstHeadingOnly(): void
    {
        $html = "<h1>Costs \$1</h1>\n<h2>Sub</h2>\n<p>Text</p>\n<h1>Second</h1>";

        $this->assertSame(
            "<div class=\"speech-title\"><h1>Costs \$1</h1>&nbsp;[B]</div>\n<h2>Sub</h2>[BAR]\n<p>Text</p>\n<h1>Second</h1>",
            GuruWisdomService::addSpeechToText($html, '[B]', '[BAR]')
        );
        $this->assertSame($html, GuruWisdomService::addSpeechToText($html, '', ''));
    }

    public function testUnreachableMediaServerMeansNoRecordingAndIsCached(): void
    {
        $cache = new Cache(new ArrayCache());

        $this->assertFalse((new SpeechAvailabilityService($cache))->exists(self::UNREACHABLE));
        $this->assertFalse($cache->psr()->get(SpeechAvailabilityService::cacheKey(self::UNREACHABLE)));
    }

    public function testCachedAnswerIsUsedWithoutARequest(): void
    {
        $cache = new Cache(new ArrayCache());
        $cache->psr()->set(SpeechAvailabilityService::cacheKey(self::UNREACHABLE), true);

        $this->assertTrue((new SpeechAvailabilityService($cache))->exists(self::UNREACHABLE));
    }
}
