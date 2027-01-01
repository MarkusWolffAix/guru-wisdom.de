<?php

declare(strict_types=1);

namespace App\Service;

use cebe\markdown\GithubMarkdown;
use InvalidArgumentException;
use RuntimeException;
use Yiisoft\Aliases\Aliases;

/**
 * GuruWisdomService
 *
 * Provides core functionalities to parse and render wisdom markdown files.
 *
 * @author Markus Wolff <markus.wolff@guru-wisdom.com>
 * @since 2026-02-13
 */
final class GuruWisdomService
{
    private const string MEDIA_BASE_URL = 'https://media.guru-wisdom.de';

    /**
     * Author of every wisdom whose front matter has no 'author'. An explicit value overrides it.
     * The pages show only the first two words (the name), not the address.
     */
    public const string DEFAULT_AUTHOR = 'Markus Wolff <markus.wolff@guru-wisdom.com>';

    /**
     * Front matter keys that are never inherited from the default-language file, because their
     * value is language specific. A locale file that lacks them falls back to its own H1 instead.
     */
    private const array NON_INHERITED_KEYS = ['title', 'subtitle', 'description'];

    /**
     * Folder (below the web root) with own, self-contained HTML pages that can be embedded
     * with [html:Name|Title|Height], e.g. simulations or small tools.
     * Convention: the page is named after the wisdom ID (<ID>.html, <ID>2.html, ...).
     * The page gets ?lang=de or ?lang=en and may use it or ignore it.
     */
    private const string HTML_BASE_PATH = '/html/';

    /**
     * MathJax formulas ($...$, $$...$$, \(...\), \[...\]) are protected from the markdown
     * parser, which would otherwise turn "F_n = F_{n-1}" into "F<em>n = F</em>{n-1}" or drop the
     * backslash of "\[". Code blocks and code spans come first in the pattern, so a "$" inside
     * code is never taken as a formula; they are left as they are.
     */
    private const string MATH_PATTERN = '/(?:^|\n)[ \t]*(?:```|~~~)[\s\S]*?\n[ \t]*(?:```|~~~)[^\n]*'
        . '|`[^`\n]+`'
        . '|\$\$[\s\S]+?\$\$'
        . '|(?<!\\\\)\$[^$\n]+?\$'
        . '|\\\\\[[\s\S]+?\\\\\]'
        . '|\\\\\([\s\S]+?\\\\\)/';

    /**
     * Start height in pixels of an embedded HTML page and the allowed range. The page
     * may report its real height to /js/htmlEmbed.js, which then resizes the iframe.
     */
    private const int HTML_DEFAULT_HEIGHT = 720;
    private const int HTML_MIN_HEIGHT = 200;
    private const int HTML_MAX_HEIGHT = 3000;

    /**
     * [html:Name|Title|Height]: Name only letters, digits, "_" and "-" (no paths),
     * Title without "|" and "]", Height digits only. Title and Height are optional.
     */
    private const string HTML_PATTERN = '/\[html:([A-Za-z0-9_-]+)(?:\|([^\|\]]*))?(?:\|(\d{1,4}))?\]/';

    /**
     * Texts for the two-click placeholders, per locale.
     */
    private const array TEXTS = [
        'de' => [
            'youtube_title' => 'Externes YouTube-Video',
            'youtube_text' => 'Mit dem Klick auf "Video laden" stimmst du zu, dass deine IP-Adresse an Server von Google übermittelt wird und Google Cookies setzen kann.',
            'youtube_more' => 'Mehr Informationen',
            'see_also' => 'siehe auch',
            'privacy' => 'Datenschutz',
            'youtube_button' => 'Video laden',
            'spotify_title' => 'Externer Spotify-Player',
            'spotify_text' => 'Mit dem Klick auf "Inhalt laden" stimmst du zu, dass deine IP-Adresse an Server von Spotify übermittelt wird und Spotify Cookies setzen kann, siehe',
            'content_button' => 'Inhalt laden',
            'video_unsupported' => 'Dein Browser unterstützt das Video-Tag nicht. Bitte aktualisiere deinen Browser.',
            'image_alt' => 'Bild zur Weisheit',
            'html_fullscreen' => 'Im Vollbild öffnen',
            'speech_play' => 'Text von einer KI-Stimme vorlesen lassen',
            'speech_close' => 'Vorlesen beenden',
            'speech_resume' => 'Abspielen (KI-Stimme)',
            'speech_pause' => 'Pause',
            'speech_position' => 'Position in der Vorlesung',
            'speech_error' => 'Die Aufnahme lässt sich gerade nicht abspielen.',
        ],
        'en' => [
            'youtube_title' => 'External YouTube video',
            'youtube_text' => 'By clicking "Load video" you agree that your IP address will be transmitted to Google servers and that Google may set cookies.',
            'youtube_more' => 'More information',
            'see_also' => 'see also',
            'privacy' => 'Privacy policy',
            'youtube_button' => 'Load video',
            'spotify_title' => 'External Spotify player',
            'spotify_text' => 'By clicking "Load content" you agree that your IP address will be transmitted to Spotify servers and that Spotify may set cookies, see',
            'content_button' => 'Load content',
            'video_unsupported' => 'Your browser does not support the video tag. Please update your browser.',
            'image_alt' => 'Image of wisdom',
            'html_fullscreen' => 'Open full screen',
            'speech_play' => 'Have the text read aloud by an AI voice',
            'speech_close' => 'Stop reading',
            'speech_resume' => 'Play (AI voice)',
            'speech_pause' => 'Pause',
            'speech_position' => 'Position in the reading',
            'speech_error' => 'The recording cannot be played right now.',
        ],
    ];

    /**
     * @var Aliases Dependency for resolving Yii path aliases.
     */
    protected Aliases $aliases;

    /**
     * In-request cache of the sorted ID list per locale.
     *
     * @var array<string, list<string>>
     */
    private array $sortedIdsCache = [];

    /**
     * Whether wisdoms from the /drafts folder are read as well (dev environment only).
     */
    private bool $draftsEnabled;

    /**
     * Initializes the class and injects required Yii3 dependencies.
     *
     * @param Aliases $aliases Component to resolve directory aliases.
     */
    public function __construct(
        Aliases $aliases,
        ?bool $draftsEnabled = null
    ) {
        $this->aliases = $aliases;

        // Drafts (the folder /drafts, outside of the web root) are only visible in the dev environment.
        $this->draftsEnabled = $draftsEnabled ?? (
            (string)($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? getenv('APP_ENV')) === 'dev'
        );

        // Without an '@drafts' alias (e.g. a reduced alias set in tests) there are no drafts.
        if ($this->draftsEnabled) {
            try {
                $aliases->get('@drafts');
            } catch (\Throwable) {
                $this->draftsEnabled = false;
            }
        }
    }

    /**
     * Whether drafts from the /drafts folder are shown (dev environment only).
     */
    public function areDraftsEnabled(): bool
    {
        return $this->draftsEnabled;
    }

    /**
     * Checks whether an ID only contains safe characters (no path separators, no dots).
     *
     * @param string $id The wisdom ID.
     * @return bool True if the ID is valid.
     */
    public function isValidId(string $id): bool
    {
        // D: "$" must not match before a trailing line break ("Name\n" is not a valid ID)
        return preg_match('/^[A-Za-z0-9_-]+$/D', $id) === 1;
    }

    /**
     * Resolves the absolute file path for a given wisdom ID with language fallback.
     * Checks /public/wisdoms/en/{id}.md first for English, then falls back to /public/wisdoms/{id}.md.
     *
     * @param string $id     The wisdom ID.
     * @param string $locale The language code ('de' or 'en').
     * @return string The absolute path to the resolved markdown file.
     * @throws InvalidArgumentException If the ID contains invalid characters.
     */
    public function getFilePath(string $id, string $locale = 'de'): string
    {
        if (!$this->isValidId($id)) {
            throw new InvalidArgumentException('Invalid wisdom ID.');
        }

        if ($locale === 'en') {
            $enPath = $this->aliases->get('@public/wisdoms/en/' . $id . '.md');
            if (is_file($enPath)) {
                return $enPath;
            }
            if ($this->draftsEnabled) {
                $enDraft = $this->aliases->get('@drafts/en/' . $id . '.md');
                if (is_file($enDraft)) {
                    return $enDraft;
                }
            }
        }

        return $this->getBasePath($id);
    }

    /**
     * Resolves the file of the default language (German): published first, then (in dev) the draft.
     * A published wisdom always wins over a draft with the same ID.
     *
     * @param string $id A valid wisdom ID.
     * @return string Absolute path. The published path if neither file exists.
     */
    private function getBasePath(string $id): string
    {
        $publicPath = $this->aliases->get('@public/wisdoms/' . $id . '.md');
        if ($this->draftsEnabled && !is_file($publicPath)) {
            $draftPath = $this->aliases->get('@drafts/' . $id . '.md');
            if (is_file($draftPath)) {
                return $draftPath;
            }
        }

        return $publicPath;
    }

    /**
     * Whether a file is a draft, i.e. lies in the /drafts folder.
     *
     * @param string $path Absolute file path.
     */
    private function isDraftFile(string $path): bool
    {
        if (!$this->draftsEnabled) {
            return false;
        }

        return str_starts_with($path, rtrim($this->aliases->get('@drafts'), '/') . '/');
    }

    /**
     * Returns the IDs of all wisdoms of a locale: the published ones and, in dev, the drafts.
     *
     * @param string $locale The language code ('de' or 'en').
     * @return list<string> IDs (unsorted).
     */
    public function getAllIds(string $locale = 'de'): array
    {
        $ids = [];
        foreach ($this->getWisdomDirectories($locale) as $dir) {
            $files = glob($dir . '*.md');
            foreach ($files !== false ? $files : [] as $file) {
                $id = basename($file, '.md');
                // Files with other names (e.g. "Name.NP.md" backups) are not wisdoms and are skipped.
                if ($this->isValidId($id)) {
                    $ids[$id] = true;
                }
            }
        }

        // PHP converts numeric string array keys to int, so cast back to string.
        return array_map('strval', array_keys($ids));
    }

    /**
     * Fingerprint of the wisdom files of a locale (ID, modification time and size of the file and,
     * for translations, of the German base file). It changes whenever a wisdom is added, removed,
     * edited or published, so cache keys built from it never serve outdated data.
     *
     * @param string $locale The language code ('de' or 'en').
     * @return string Hash, with a "d" suffix when drafts are included.
     */
    public function getContentStamp(string $locale = 'de'): string
    {
        // PHP caches file stats; without this a long-running worker would never see edits.
        clearstatcache();

        $parts = [];
        foreach ($this->getAllIds($locale) as $id) {
            $path = $this->getFilePath($id, $locale);
            $base = $this->getBasePath($id);
            $part = $id . ':' . (int)@filemtime($path) . ':' . (int)@filesize($path);
            if ($base !== $path) {
                $part .= ':' . (int)@filemtime($base) . ':' . (int)@filesize($base);
            }
            $parts[] = $part;
        }
        sort($parts);

        return md5(implode('|', $parts)) . ($this->draftsEnabled ? 'd' : '');
    }

    /**
     * Sanitizes the requested ID and ensures the corresponding file exists.
     * Invalid or unknown IDs fall back to a random existing wisdom.
     *
     * @param string|mixed $id     The requested wisdom ID.
     * @param string       $locale The language code ('de' or 'en').
     * @return string The sanitized and valid file ID.
     * @throws RuntimeException If no wisdom files exist at all.
     */
    public function sanitizeId($id, string $locale = 'de'): string
    {
        $id = is_scalar($id) ? (string)$id : '';

        if ($this->isValidId($id) && is_file($this->getFilePath($id, $locale))) {
            return $id;
        }

        $files = glob($this->getWisdomsDirectory($locale) . '*.md');
        if ($files === false || $files === []) {
            throw new RuntimeException('No wisdom files found.');
        }

        return basename($files[array_rand($files)], '.md');
    }

    /**
     * Generates the HTML string for the wisdom's image.
     * Uses /images/en/ for English requests, relying on NGINX for fallback.
     *
     * @param string|mixed $id     The unique identifier of the wisdom.
     * @param string       $locale The language code ('de' or 'en').
     * @return string The HTML `<picture>` element.
     */
    public function getImageHtml($id, string $locale = 'de'): string
    {
        $subDir = ($locale === 'en') ? 'en/' : '';
        $url = self::MEDIA_BASE_URL . '/images/' . $subDir . rawurlencode((string)$id);

        $safeWebp = htmlspecialchars($url . '.webp', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeJpg = htmlspecialchars($url . '.jpg', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeAlt = htmlspecialchars(
            $this->t('image_alt', $locale) . ' ' . (string)$id,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        return '
        <picture>
            <source srcset="' . $safeWebp . '" type="image/webp">
            <img src="' . $safeJpg . '" alt="' . $safeAlt . '" class="img-fluid" fetchpriority="high">
        </picture>
        ';
    }

    /**
     * Whether the wisdom has a spoken audio file. "audio: false" in the front matter switches the player
     * off (wisdoms that only embed a song, e.g. via Spotify); wisdomMediaGate.sh then expects no audio and no reel.
     *
     * @param array<array-key, mixed> $data Parsed wisdom (parseFile) or front matter (getFrontMatter).
     */
    public static function hasAudio(array $data): bool
    {
        return !self::isSwitchedOff($data['audio'] ?? null);
    }

    /**
     * Whether the page offers the spoken recording of the text. Every published wisdom has one, drafts never do.
     * "speech: false" in the front matter hides the button until the recording is uploaded.
     *
     * @param array<array-key, mixed> $data Parsed wisdom (parseFile) or front matter (getFrontMatter).
     */
    public static function hasSpeech(array $data): bool
    {
        return empty($data['draft']) && !self::isSwitchedOff($data['speech'] ?? null);
    }

    private static function isSwitchedOff(mixed $value): bool
    {
        return is_string($value) && in_array(strtolower(trim($value)), ['false', 'no', 'off', '0'], true);
    }

    /**
     * Generates the HTML string for the wisdom's audio player.
     * Uses /audio/en/ for English requests, relying on NGINX for fallback.
     *
     * @param string|mixed $id     The unique identifier of the wisdom.
     * @param string       $locale The language code ('de' or 'en').
     * @return string The HTML `<audio>` element.
     */
    public function getAudioHtml($id, string $locale = 'de'): string
    {
        $subDir = ($locale === 'en') ? 'en/' : '';
        $url = self::MEDIA_BASE_URL . '/audio/' . $subDir . rawurlencode((string)$id) . '.mp3';
        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<audio controls preload="metadata"> <source src="' . $safeUrl . '" type="audio/mpeg"> </audio>';
    }

    /**
     * URL of the spoken recording of the wisdom text (not the song, see getAudioHtml()).
     * Whether the page offers it is decided by hasSpeech().
     *
     * @param string $id     The wisdom ID.
     * @param string $locale The language code ('de' or 'en').
     */
    public static function getSpeechUrl(string $id, string $locale = 'de'): string
    {
        return self::MEDIA_BASE_URL . '/audio/speech/' . ($locale === 'en' ? 'en/' : '') . rawurlencode($id) . '.m4a';
    }

    /**
     * Button that reads the wisdom aloud. /js/speech.js loads the recording on the first click only.
     * The tooltip names the AI voice (required by OpenAI). It also shows for a few seconds when the
     * reading starts, because touch screens have no hover.
     *
     * @param string $id     The wisdom ID.
     * @param string $locale The language code ('de' or 'en').
     * @return string The HTML `<button>` element and its tooltip.
     */
    public function getSpeechButtonHtml(string $id, string $locale = 'de'): string
    {
        $url = self::getSpeechUrl($id, $locale);
        $play = $this->t('speech_play', $locale);

        // Ear icon: Tabler Icons (MIT)
        return '<button type="button" class="speech-btn" data-src="' . $url . '" data-label-play="' . $play
            . '" data-label-close="' . $this->t('speech_close', $locale) . '" aria-label="' . $play . '">'
            . '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<path d="M6 10a7 7 0 1 1 13 3.6a10 10 0 0 1 -2 2a8 8 0 0 0 -2 3a4.5 4.5 0 0 1 -6.8 1.4"/><path d="M10 10a3 3 0 1 1 5 2.2"/></svg>'
            . '</button><span class="speech-tip" aria-hidden="true">' . $play . '</span>';
    }

    /**
     * Slim line with play/pause, time and position slider. Hidden until the ear is clicked.
     *
     * @param string $locale The language code ('de' or 'en').
     */
    public function getSpeechBarHtml(string $locale = 'de'): string
    {
        $resume = $this->t('speech_resume', $locale);

        return '<div class="speech-bar" data-error="' . $this->t('speech_error', $locale) . '" hidden>'
            . '<button type="button" class="speech-toggle" data-label-play="' . $resume . '" data-label-pause="'
            . $this->t('speech_pause', $locale) . '" title="' . $resume . '" aria-label="' . $resume . '">'
            . '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">'
            . '<path class="speech-icon-play" d="M7 4.5v15l12 -7.5z"/>'
            . '<path class="speech-icon-pause" d="M6 5h4v14h-4zM14 5h4v14h-4z"/></svg></button>'
            . '<span class="speech-time">0:00</span>'
            . '<input type="range" class="speech-seek" min="0" max="0" step="1" value="0" aria-label="' . $this->t('speech_position', $locale) . '">'
            . '<span class="speech-duration"></span>'
            . '<span class="speech-error" aria-live="polite"></span>'
            . '</div>';
    }

    /**
     * Puts the button behind the first H1 of the rendered text and the bar below it (below the
     * subtitle if an H2 follows directly). The page hides its own title while the text is open.
     */
    public static function addSpeechToText(string $html, string $button, string $bar): string
    {
        if ($button === '') {
            return $html;
        }

        return preg_replace_callback(
            '~(<h1>.*?</h1>)(\s*<h2>.*?</h2>)?~s',
            static fn (array $m): string => '<div class="speech-title">' . $m[1] . '&nbsp;' . $button . '</div>'
                . ($m[2] ?? '') . $bar,
            $html,
            1
        ) ?? $html;
    }

    /**
     * Retrieves the previous, current, and next IDs for navigation.
     *
     * @param string|null $id     The current wisdom ID.
     * @param string      $locale The language code ('de' or 'en').
     * @return array{prev: string|null, current: string|null, next: string|null}
     */
    public function getNavigationIds(?string $id = null, string $locale = 'de'): array
    {
        $sortedIds = $this->getSortedWisdomIds(null, $locale);
        $count = count($sortedIds);
        $currentIndex = $id === null ? false : array_search($id, $sortedIds, true);

        $prevId = ($currentIndex !== false && $currentIndex > 0) ? $sortedIds[$currentIndex - 1] : null;
        $nextId = ($currentIndex !== false && $currentIndex < $count - 1) ? $sortedIds[$currentIndex + 1] : null;

        return ['prev' => $prevId, 'current' => $id, 'next' => $nextId];
    }

    /**
     * Processes custom placeholders in a string and converts them into HTML components.
     *
     * @param string $text   The raw text containing placeholders.
     * @param string $locale The language code ('de' or 'en').
     * @return string The processed text with valid HTML tags.
     */
    public function processPlaceholders(string $text, string $locale = 'de'): string
    {
        $mediaSubDir = ($locale === 'en') ? 'en/' : '';
        $t = fn(string $key): string => $this->t($key, $locale);

        // 1. YouTube placeholders (two-click solution)
        $text = preg_replace_callback('/\[youtube:([a-zA-Z0-9_-]+)\]/', function (array $matches) use ($t) {
            $safeUrl = 'https://www.youtube-nocookie.com/embed/'
                . htmlspecialchars($matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            return '<div class="two-click-container my-4" data-type="youtube" data-src="' . $safeUrl . '" style="max-width: 640px;">
                <div class="two-click-placeholder p-4 text-center" style="background-color: #f8f9fa; border: 1px solid #dee2e6; border-radius: 8px;">
                    <p class="mb-3"><strong>' . $t('youtube_title') . '</strong></p>
                    <p class="mb-3 small">' . $t('youtube_text') . '
                    <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . $t('youtube_more') . '</a>, ' . $t('see_also') . '
                    <a href="./privacy#externe-medien">' . $t('privacy') . '</a>.
                    </p>
                    <button class="btn btn-primary mt-1 load-media-btn">' . $t('youtube_button') . '</button>
                </div>
            </div>';
        }, $text) ?? $text;

        // 2. Spotify placeholders
        $text = preg_replace_callback(
            '/\[spotify:(track|album|playlist|artist|episode|show):([a-zA-Z0-9]+)\]/',
            function (array $matches) use ($t) {
                $safeType = htmlspecialchars($matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $safeId = htmlspecialchars($matches[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $safeUrl = 'https://open.spotify.com/embed/' . $safeType . '/' . $safeId . '?utm_source=generator';

                return '<div class="two-click-container my-4" data-type="spotify" data-src="' . $safeUrl . '" style="max-width: 640px;">
                <div class="two-click-placeholder p-4 text-center" style="background-color: #f8f9fa; border: 1px solid #dee2e6; border-radius: 12px;">
                    <p class="mb-3"><strong>' . $t('spotify_title') . '</strong></p>
                    <p class="mb-3 small">' . $t('spotify_text') . ' <a href="./privacy#externe-medien">' . $t('privacy') . '</a>.</p>
                    <button class="btn btn-success mt-1 load-media-btn">' . $t('content_button') . '</button>
                </div>
            </div>';
            },
            $text
        ) ?? $text;

        // 3. Image placeholders
        $text = preg_replace_callback(
            '/\[image:([^\|\]]+)(?:\|([^\]]+))?\]/',
            function (array $matches) use ($mediaSubDir) {
                $filename = basename(trim($matches[1]));
                $baseName = pathinfo($filename, PATHINFO_FILENAME);

                $baseUrl = self::MEDIA_BASE_URL . '/images/' . $mediaSubDir . rawurlencode($baseName);
                $altText = isset($matches[2]) ? trim($matches[2]) : '';

                $safeWebpUrl = htmlspecialchars($baseUrl . '.webp', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $safeFallbackUrl = htmlspecialchars($baseUrl . '.jpg', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $safeAlt = htmlspecialchars($altText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                return '<picture>
                <source srcset="' . $safeWebpUrl . '" type="image/webp">
                <img src="' . $safeFallbackUrl . '" alt="' . $safeAlt . '" class="img-fluid my-4" style="max-width: 100%; height: auto; border-radius: 8px;">
            </picture>';
            },
            $text
        ) ?? $text;

        // 4. Video placeholders
        $text = preg_replace_callback(
            '/\[video:([^\]]+)\]/',
            function (array $matches) use ($mediaSubDir, $t) {
                $filename = basename(trim($matches[1]));
                $videoUrl = self::MEDIA_BASE_URL . '/video/' . $mediaSubDir . rawurlencode($filename) . '.mp4';
                $safeVideoUrl = htmlspecialchars($videoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                return '<div class="my-4 text-center">
                <video controls preload="metadata" style="max-width: 100%; width: 640px; border-radius: 8px; background-color: #000;">
                    <source src="' . $safeVideoUrl . '" type="video/mp4">
                    ' . $t('video_unsupported') . '
                </video>
            </div>';
            },
            $text
        ) ?? $text;

        // 5. Own HTML pages: self-hosted HTML from /html/ in an iframe.
        //    [html:Name], [html:Name|Title] or [html:Name|Title|Height]
        //    The page makes no requests to third parties, so no two-click consent is needed.
        $text = preg_replace_callback(
            self::HTML_PATTERN,
            function (array $matches) use ($locale, $t) {
                $name = $matches[1];
                $title = trim($matches[2] ?? '');
                if ($title === '') {
                    $title = $name;
                }
                $height = self::HTML_DEFAULT_HEIGHT;
                if (isset($matches[3]) && $matches[3] !== '') {
                    $height = max(self::HTML_MIN_HEIGHT, min(self::HTML_MAX_HEIGHT, (int)$matches[3]));
                }

                $url = self::HTML_BASE_PATH . rawurlencode($name) . '.html?lang=' . ($locale === 'en' ? 'en' : 'de');
                $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                return '<figure class="html-embed my-4">
                <iframe src="' . $safeUrl . '" title="' . $safeTitle . '" loading="lazy" data-autoheight="true" style="display: block; width: 100%; height: ' . $height . 'px; border: 0; border-radius: 8px;"></iframe>
                <figcaption class="small text-end mt-1"><a href="' . $safeUrl . '" target="_blank" rel="noopener">' . $t('html_fullscreen') . '</a></figcaption>
            </figure>';
            },
            $text
        ) ?? $text;

        return $text;
    }

    /**
     * Parses the markdown file, handles fallbacks, and renders the HTML.
     *
     * @param string $id       The unique identifier of the wisdom.
     * @param string $locale   The language code ('de' or 'en').
     * @param bool   $autoSave Deprecated and ignored. Kept for backwards compatibility.
     * @return array Front matter data plus 'htmloutput'; empty array if the file cannot be read.
     */
    public function parseFile(string $id, string $locale = 'de', bool $autoSave = false): array
    {
        $data = $this->loadMergedData($id, $locale);
        if ($data === null) {
            return [];
        }

        $this->applyFallbacks($data);

        // Replace placeholders by neutral tokens BEFORE markdown parsing, so that characters like
        // "_" or "*" in YouTube IDs, file names or alt texts cannot be turned into <em>/<strong>.
        $stash = [];
        $rawMarkdown = $data['raw_markdown'] ?? null;
        $markdown = $this->protectPlaceholders(is_string($rawMarkdown) ? $rawMarkdown : '', $locale, $stash);

        // Same for MathJax formulas: they must reach the browser exactly as written.
        $mathStash = [];
        $markdown = self::protectMath($markdown, $mathStash);

        $parser = new GithubMarkdown();
        $html = $parser->parse($markdown);

        // Restore the real HTML. Unwrap block elements from the <p> the parser put around the token.
        $replacements = [];
        foreach ($stash as $token => $placeholderHtml) {
            $replacements['<p>' . $token . '</p>'] = $placeholderHtml;
            $replacements[$token] = $placeholderHtml;
        }
        // Formulas are inline text: no unwrapping, the surrounding <p> stays.
        $replacements += $mathStash;
        $data['htmloutput'] = strtr($html, $replacements);

        unset($data['raw_markdown']);

        return $data;
    }

    /**
     * Returns only the front matter of a wisdom, without rendering the markdown.
     *
     * For a non-default locale the front matter of the default (German) file is the base, and the
     * keys of the locale file override it. So a translation only needs to contain what differs.
     * 'title', 'subtitle' and 'description' are never inherited. 'id' is always the file name.
     * Title and subtitle fall back to the headings of the markdown, as in parseFile().
     *
     * @param string $id     The wisdom ID.
     * @param string $locale The language code ('de' or 'en').
     * @return array Front matter data; empty array if the file cannot be read.
     */
    public function getFrontMatter(string $id, string $locale = 'de'): array
    {
        $data = $this->loadMergedData($id, $locale);
        if ($data === null) {
            return [];
        }

        // Same title/subtitle fallbacks as parseFile(), so both methods return the same front matter.
        $this->applyFallbacks($data);
        unset($data['raw_markdown']);

        return $data;
    }

    /**
     * Reads a wisdom file, merges the default-language front matter below it and sets the ID.
     *
     * @param string $id     The wisdom ID.
     * @param string $locale The language code ('de' or 'en').
     * @return array|null Front matter plus 'raw_markdown', or null if the file cannot be read.
     */
    private function loadMergedData(string $id, string $locale): ?array
    {
        if (!$this->isValidId($id)) {
            return null;
        }

        $filePath = $this->getFilePath($id, $locale);
        if (!is_file($filePath)) {
            return null;
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            return null;
        }

        $data = $this->extractFrontMatter($content);

        $basePath = $this->getBasePath($id);
        if ($basePath !== $filePath && is_file($basePath)) {
            $baseContent = file_get_contents($basePath);
            if ($baseContent !== false) {
                $base = $this->extractFrontMatter($baseContent);
                unset($base['raw_markdown']);

                foreach ($base as $key => $value) {
                    if (in_array($key, self::NON_INHERITED_KEYS, true)) {
                        continue;
                    }
                    if (!array_key_exists($key, $data) || $data[$key] === '' || $data[$key] === []) {
                        $data[$key] = $value;
                    }
                }
            }
        }

        // After the inheritance above, so an author set in the German file also counts for the translation.
        if (empty($data['author'])) {
            $data['author'] = self::DEFAULT_AUTHOR;
        }

        // The file name is the ID. A front matter 'id' is ignored.
        $data['id'] = $id;

        // Wisdoms from the /drafts folder are marked (dev environment only).
        $data['draft'] = $this->isDraftFile($filePath) || $this->isDraftFile($basePath);

        return $data;
    }

    /**
     * Returns wisdom IDs sorted by their front matter date, newest first.
     *
     * @param array|null $ids    Optional subset of IDs to sort. If empty, all wisdoms are used.
     * @param string     $locale The language code ('de' or 'en').
     * @return list<string> Sorted IDs.
     */
    public function getSortedWisdomIds(?array $ids = null, string $locale = 'de'): array
    {
        $useCache = empty($ids);
        if ($useCache && isset($this->sortedIdsCache[$locale])) {
            return $this->sortedIdsCache[$locale];
        }

        $path = $this->getWisdomsDirectory($locale);
        /** @var array<array-key, string> $wisdomsToSort numeric IDs would become int keys */
        $wisdomsToSort = [];

        if (!empty($ids)) {
            foreach ($ids as $id) {
                $id = (string)$id;
                if (!$this->isValidId($id)) {
                    continue;
                }

                $file = $path . $id . '.md';
                if (!is_file($file)) {
                    $file = $this->getBasePath($id);
                }
                if (is_file($file)) {
                    $wisdomsToSort[$id] = $file;
                }
            }
        } else {
            foreach ($this->getWisdomDirectories($locale) as $dir) {
                $files = glob($dir . '*.md');
                foreach ($files !== false ? $files : [] as $file) {
                    $fileId = basename($file, '.md');
                    // Files that are not valid wisdom IDs (e.g. "Name.NP.md") are skipped.
                    if (!$this->isValidId($fileId)) {
                        continue;
                    }
                    // A published wisdom wins over a draft with the same ID (published dir comes first).
                    $wisdomsToSort[$fileId] ??= $file;
                }
            }
        }

        // Read only the first 1024 bytes of each file for performance
        $filesWithDate = [];
        foreach ($wisdomsToSort as $id => $file) {
            $timestamp = $this->readDateTimestamp($file);

            // A translation without its own date uses the date of the default-language file.
            if ($timestamp === 0) {
                $basePath = $this->getBasePath((string)$id);
                if ($basePath !== $file && is_file($basePath)) {
                    $timestamp = $this->readDateTimestamp($basePath);
                }
            }

            $filesWithDate[] = [
                // PHP converts numeric string array keys to int, so cast back to string.
                'id' => (string)$id,
                'timestamp' => $timestamp,
            ];
        }

        // Newest first; ties are sorted by ID so the order stays stable
        usort($filesWithDate, static function (array $a, array $b): int {
            return [$b['timestamp'], $a['id']] <=> [$a['timestamp'], $b['id']];
        });

        $sortedIds = array_column($filesWithDate, 'id');

        if ($useCache) {
            $this->sortedIdsCache[$locale] = $sortedIds;
        }

        return $sortedIds;
    }

    /**
     * Reads the front matter date of a file (first 1024 bytes only) as a Unix timestamp.
     *
     * @param string $file Absolute file path.
     * @return int The timestamp, or 0 if there is no valid date.
     */
    private function readDateTimestamp(string $file): int
    {
        $content = file_get_contents($file, false, null, 0, 1024);
        if ($content !== false && preg_match('/^date:[ \t]*(.+)$/im', $content, $matches)) {
            return strtotime(trim($matches[1], " \t\n\r\0\x0B\"'")) ?: 0;
        }

        return 0;
    }

    /**
     * Returns all directories that hold wisdoms of a locale (each with trailing slash):
     * the published directory first, then, in dev, the matching drafts directory.
     * English falls back to the German directory if there is no /en directory, as in getWisdomsDirectory().
     *
     * @param string $locale The language code ('de' or 'en').
     * @return list<string> Absolute directory paths.
     */
    private function getWisdomDirectories(string $locale): array
    {
        $directories = [$this->getWisdomsDirectory($locale)];

        if ($this->draftsEnabled) {
            $draftsDir = rtrim($this->aliases->get('@drafts'), '/') . '/';
            $enDraftsDir = $draftsDir . 'en/';
            $directories[] = ($locale === 'en' && is_dir($enDraftsDir)) ? $enDraftsDir : $draftsDir;
        }

        return array_values(array_unique($directories));
    }

    /**
     * Returns the wisdom directory for a locale (with trailing slash), falling back to the default one.
     *
     * @param string $locale The language code ('de' or 'en').
     * @return string Absolute directory path.
     */
    private function getWisdomsDirectory(string $locale): string
    {
        if ($locale === 'en') {
            $enDir = $this->aliases->get('@public/wisdoms/en/');
            if (is_dir($enDir)) {
                return $enDir;
            }
        }

        return $this->aliases->get('@public/wisdoms/');
    }

    /**
     * Returns a translated text for the given key, falling back to German.
     *
     * @param string $key    The text key.
     * @param string $locale The language code ('de' or 'en').
     * @return string The text.
     */
    private function t(string $key, string $locale): string
    {
        return self::TEXTS[$locale][$key] ?? self::TEXTS['de'][$key] ?? $key;
    }

    /**
     * Replaces MathJax formulas with unique tokens and stores them, HTML-escaped but otherwise
     * unchanged, in $stash. Code blocks and code spans are left untouched.
     *
     * @param string               $markdown The markdown (placeholders already replaced).
     * @param array<string,string> $stash    Receives token => escaped formula.
     * @return string Markdown with tokens instead of formulas.
     */
    public static function protectMath(string $markdown, array &$stash): string
    {
        return (string)preg_replace_callback(self::MATH_PATTERN, function (array $matches) use (&$stash): string {
            $match = $matches[0];
            $trimmed = ltrim($match);
            if (str_starts_with($trimmed, '`') || str_starts_with($trimmed, '~~~')) {
                return $match;
            }
            $token = 'WISDOMMATH' . count($stash) . 'X';
            $stash[$token] = htmlspecialchars($match, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');

            return $token;
        }, $markdown);
    }

    /**
     * Replaces all placeholders with unique tokens and stores the rendered HTML in $stash.
     *
     * @param string               $markdown The raw markdown.
     * @param string               $locale   The language code ('de' or 'en').
     * @param array<string,string> $stash    Receives token => HTML.
     * @return string Markdown with tokens instead of placeholders.
     */
    private function protectPlaceholders(string $markdown, string $locale, array &$stash): string
    {
        $pattern = '/\[(?:youtube:[a-zA-Z0-9_-]+'
            . '|spotify:(?:track|album|playlist|artist|episode|show):[a-zA-Z0-9]+'
            . '|image:[^\|\]]+(?:\|[^\]]+)?'
            . '|video:[^\]]+'
            . '|html:[A-Za-z0-9_-]+(?:\|[^\|\]]*)?(?:\|\d{1,4})?)\]/';

        return (string)preg_replace_callback($pattern, function (array $matches) use ($locale, &$stash): string {
            $token = 'WISDOMPH' . count($stash) . 'X';
            $stash[$token] = $this->processPlaceholders($matches[0], $locale);

            return $token;
        }, $markdown);
    }

    /**
     * Extracts YAML Front Matter and separates the raw text.
     *
     * @param string $content The raw content of the markdown file.
     * @return array Parsed front matter properties along with the 'raw_markdown' string.
     */
    private function extractFrontMatter(string $content): array
    {
        // Strip UTF-8 BOM
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        $data = ['raw_markdown' => trim($content)];

        if (preg_match('/\A---[ \t]*\R(?:(.*?)\R)?---[ \t]*(?:\R(.*))?\z/s', $content, $matches)) {
            $data['raw_markdown'] = trim($matches[2] ?? '');
            $lines = preg_split('/\R/', trim($matches[1] ?? '')) ?: [];

            foreach ($lines as $line) {
                if (preg_match('/^([a-zA-Z0-9_-]+)\s*:\s*(.*)$/', trim($line), $lineMatches)) {
                    $key = strtolower(trim($lineMatches[1]));
                    $value = trim($lineMatches[2], " \t\n\r\0\x0B\"'");

                    if ($key === 'raw_markdown') {
                        continue; // never let front matter overwrite the content
                    }

                    // Inline list ["a", "b"]: one clean string per entry, without quotes and empty entries
                    if (preg_match('/^\[(.*)\]$/', $value, $arrayMatches)) {
                        $value = array_values(array_filter(
                            array_map(
                                static fn (string $item): string => trim($item, " \t\"'"),
                                explode(',', $arrayMatches[1])
                            ),
                            static fn (string $item): bool => $item !== ''
                        ));
                    }
                    $data[$key] = $value;
                }
            }
        }

        return $data;
    }

    /**
     * Handles missing titles and splits H1 headings containing a colon.
     *
     * @param array &$data A reference to the parsed data array.
     * @return bool True if any modifications were made.
     */
    private function applyFallbacks(array &$data): bool
    {
        $updated = false;

        $rawMarkdown = $data['raw_markdown'] ?? null;
        $markdown = is_string($rawMarkdown) ? $rawMarkdown : '';

        // Detect H1 with a colon and split it into H1 + H2
        $markdown = preg_replace_callback(
            '/^#[ \t]+([^:\n]+):[ \t]*(.+)$/m',
            function (array $matches) use (&$data, &$updated) {
                $mainTitle = trim($matches[1]);
                $subTitle = trim($matches[2]);

                if (empty($data['title'])) {
                    $data['title'] = $mainTitle;
                }
                if (empty($data['subtitle'])) {
                    $data['subtitle'] = $subTitle;
                }

                $updated = true;

                return '# ' . $mainTitle . "\n## " . $subTitle;
            },
            $markdown
        ) ?? $markdown;
        $data['raw_markdown'] = $markdown;

        // Fallback for title
        if (empty($data['title'])) {
            if (preg_match('/^#[ \t]+(.+)$/m', $markdown, $titleMatches)) {
                $data['title'] = trim($titleMatches[1]);
                $updated = true;
            } else {
                $data['title'] = 'Unknown Wisdom';
            }
        }

        // Fallback for subtitle
        if (empty($data['subtitle']) && preg_match('/^##[ \t]+(.+)$/m', $markdown, $subMatches)) {
            $data['subtitle'] = trim($subMatches[1]);
            $updated = true;
        }

        return $updated;
    }
}