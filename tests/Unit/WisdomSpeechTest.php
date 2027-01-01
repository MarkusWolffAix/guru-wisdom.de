<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\GuruWisdomService;
use PHPUnit\Framework\TestCase;
use Yiisoft\Aliases\Aliases;

/**
 * Read aloud button: HTML, place in the text and the switch in the front matter.
 */
final class WisdomSpeechTest extends TestCase
{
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

    public function testSwitchAndDraftsHideTheButton(): void
    {
        $this->assertTrue(GuruWisdomService::hasSpeech([]));
        $this->assertTrue(GuruWisdomService::hasSpeech(['draft' => false, 'audio' => 'false']));
        $this->assertFalse(GuruWisdomService::hasSpeech(['speech' => 'false']));
        $this->assertFalse(GuruWisdomService::hasSpeech(['draft' => true]));
    }

    public function testEnglishInheritsTheSwitch(): void
    {
        $dir = sys_get_temp_dir() . '/wisdom-speech-' . bin2hex(random_bytes(4));
        mkdir($dir . '/wisdoms/en', 0777, true);
        file_put_contents($dir . '/wisdoms/Silent.md', "---\nspeech: false\n---\n# Still\n");
        file_put_contents($dir . '/wisdoms/en/Silent.md', "---\ndescription: \"x\"\n---\n# Silent\n");

        try {
            $service = new GuruWisdomService(new Aliases(['@public' => $dir]), false);
            $this->assertFalse(GuruWisdomService::hasSpeech($service->parseFile('Silent', 'de')));
            $this->assertFalse(GuruWisdomService::hasSpeech($service->parseFile('Silent', 'en')));
        } finally {
            unlink($dir . '/wisdoms/en/Silent.md');
            unlink($dir . '/wisdoms/Silent.md');
            rmdir($dir . '/wisdoms/en');
            rmdir($dir . '/wisdoms');
            rmdir($dir);
        }
    }
}
