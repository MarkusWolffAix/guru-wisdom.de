<?php

declare(strict_types=1);

use App\Web\Shared\AssetUrl;
use Yiisoft\Html\Html; 
use Yiisoft\View\WebView;

/**
 * For clean IDE support (like in PhpStorm), it is good practice 
 * to declare the available variables at the top of the template:
 *
 * @var string      $id             The unique identifier of the wisdom.
 * @var string      $title          The main title of the wisdom.
 * @var string      $subtitle       The subtitle (if available).
 * @var string      $wisdomText     The parsed HTML text/markdown content.
 * @var string      $image          The rendered HTML string for the image.
 * @var string      $audio          The rendered HTML string for the audio player.
 * @var string      $speechButton   Button that reads the text aloud (empty without a recording).
 * @var string      $speechBar      Time, slider and AI voice note of the reading (empty without a recording).
 * @var string|null $description    A short description or excerpt.
 * @var string|null $prevId         The ID of the previous wisdom (for navigation).
 * @var string|null $nextId         The ID of the next wisdom (for navigation).
 * @var string      $currentUrl     The dynamic absolute URL from request.
 * @var string|null $datePublished  Publish date (if available, can be used for structured data and meta tags)
 * @var string|null $publisherName  Publisher name (if available, can be used for structured data and meta tags)
 * @var string|null $authorName     Author name (if available, can be used for structured data and meta tags)
 * @var WebView     $this           The view component rendering this template.
 */


$this->setTitle($title);
// One description for meta, Open Graph, Twitter and JSON-LD; the visible preview keeps $description
$metaDescription = !empty($description) ? $description : 'Entdecke tiefgründige Weisheiten und Zitate für jeden Tag. Lass dich inspirieren und finde neue Perspektiven für dein Leben.';
$this->registerMeta(['name' => 'description', 'content' => $metaDescription], 'description');

if (!empty($keywords)) {
    $this->registerMeta(['name' => 'keywords', 'content' => "$keywords"], 'keywords');
} else {
    $this->registerMeta(['name' => 'keywords', 'content' => 'Weisheiten, Zitate, Inspiration, Philosophie, Spiritualität, Nordische Mythologie, Guru-Wisdom'], 'keywords');
}
$ogImageUrl = 'https://media.guru-wisdom.de/images/' . $id . '.jpg';
$finalPublisher = !empty($publisherName) ? $publisherName : 'GURU Wisdom';
$finalAuthor = 'Markus Wolff'; // Standard-Fallback, falls gar nichts angegeben ist
if (!empty($authorName)) {
    $authorWords = explode(' ', trim($authorName));
    $finalAuthor = implode(' ', array_slice($authorWords, 0, 2));
}


$this->registerMeta(['property' => 'og:title', 'content' => $title], 'og:title');
$this->registerMeta(['property' => 'og:description', 'content' => $metaDescription], 'og:description');
$this->registerMeta(['property' => 'og:image', 'content' => $ogImageUrl], 'og:image');
$this->registerMeta(['property' => 'og:url', 'content' => $currentUrl], 'og:url');
$this->registerMeta(['property' => 'og:type', 'content' => 'article'], 'og:type'); 


$this->registerMeta(['name' => 'twitter:card', 'content' => 'summary_large_image'], 'twitter:card');
$this->registerMeta(['name' => 'twitter:title', 'content' => $title], 'twitter:title');
$this->registerMeta(['name' => 'twitter:description', 'content' => $metaDescription], 'twitter:description');
$this->registerMeta(['name' => 'twitter:image', 'content' => $ogImageUrl], 'twitter:image');

$this->registerLinkTag(Html::link($currentUrl, ['rel' => 'canonical']));

$this->registerMeta(['name' => 'theme-color', 'content' => '#ffffff'], 'theme-color');

$schemaData = [
    '@context' => 'https://schema.org',
    '@type' => 'Article',
    'headline' => $title,
    'description' => $metaDescription,
    'image' => [
        $ogImageUrl
    ],
    'author' => [
        '@type' => 'Person',
        'name' => $finalAuthor, 
        'url' => 'https://guru-wisdom.de/impressum' 
    ],
    'publisher' => [
        '@type' => 'Organization',
        'name' => $finalPublisher, 
        'logo' => [
            '@type' => 'ImageObject',
            'url' => 'https://guru-wisdom.de/images/logo/GuruWisdom.jpg'
        ]
    ],
    'mainEntityOfPage' => [
        '@type' => 'WebPage',
        '@id' => $currentUrl
    ]
];

// Falls ein Datum im Markdown hinterlegt war, fügen wir es ISO 8601 formatiert hinzu
if (!empty($datePublished) && ($publishedTs = strtotime($datePublished)) !== false) {
    $schemaData['datePublished'] = date('c', $publishedTs);
}

// JSON_HEX_TAG and JSON_HEX_AMP escape < > &, so a "</script>" in a title cannot end the script block
$jsonLd = json_encode($schemaData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>

    <script type="application/ld+json"><?= $jsonLd ?></script>


    <div class="d-flex justify-content-center w-100">
      <div class="wisdom-card w-100">
        
        <div class="image-container"><?= $image ?>  </div>
        
        <div class="action-bar">
            <?= Html::a(
                Html::img('/images/icons/ArrowLeft.jpg')
                    ->id('before-button')
                    ->alt('previous wisdom')
                    ->attribute('width', '24'),
                '/' . ($prevId ?? '')
            )->class('nav-btn')->attribute('aria-label', 'Previous wisdom') ?>

            <div class="audio-player"><?= $audio ?></div>
            <button id="toggle-button" class="nav-btn" aria-label="Show details">
                <img id="lupe-icon" src="/images/icons/MagnifyingGlass.jpg" alt="show details" width="24">
            </button>

            <?= Html::a(
                Html::img('/images/icons/ArrowRight.jpg')
                    ->id('next-button')
                    ->alt('next wisdom')
                    ->attribute('width', '24'),
                '/' . ($nextId ?? '')
            )->class('nav-btn')->attribute('aria-label', 'Next wisdom') ?>
        
        </div>
        
        <?php if (!empty($isDraft)): ?>
        <div class="alert alert-warning text-center mb-0 py-2" role="alert"><strong>Entwurf: nur in der Entwicklungsumgebung sichtbar, nicht veröffentlicht.</strong></div>
        <?php endif; ?>
        <?php if (!empty($scheduledFor)): ?>
        <div class="alert alert-info text-center mb-0 py-2" role="alert"><strong>Geplant: erscheint am <?= htmlspecialchars(date('d.m.Y', (int)strtotime((string)$scheduledFor))) ?>, bis dahin nur in der Entwicklungsumgebung sichtbar.</strong></div>
        <?php endif; ?>

        <div class="preview-container" id="previewContainer">
            <div class="preview-content">
                <div class="p-4 pb-2 text-center">
                    <?php if ($speechButton !== ''): ?><div class="speech-title"><h1><?= Html::encode($title) ?></h1>&nbsp;<?= $speechButton ?></div>
                    <?php else: ?><h1 class="mb-2"><?= Html::encode($title) ?></h1>
                    <?php endif; ?><?php if (!empty($subtitle)): ?><h2 class="text-muted mb-3" style="font-size: 1.2rem;"><?= Html::encode($subtitle) ?></h2>
                    <?php endif; ?><?= $speechBar ?><?php if (!empty($description)): ?><p style="font-size: 1.1rem; color: #555;"><?= Html::encode($description) ?></p>
                    <?php endif; ?> 
                </div>
            </div>
        </div>
        
        <div class="text-container" id="detailsContainer">
            <div class="text-content">
                <div id="markdown-body" class="p-4">
                    <?= $wisdomText ?>
                </div>
            </div>
        </div>
      </div>
    </div>
<?php if (empty($isDraft) && empty($scheduledFor)): ?>
    <?php // Reader count: plain image, no JavaScript, no cookie, never cached (App\Web\Hit\Action) ?>
    <img src="/hit/<?= Html::encode($id) ?>" width="1" height="1" alt="" aria-hidden="true" style="position:absolute;left:-9999px">
<?php endif; ?>
<?php
if ($speechButton !== '') {
    $this->registerJsFile(AssetUrl::versioned('/js/speech.js'), WebView::POSITION_HEAD, ['defer' => true]);
}

// Auto height for own HTML pages embedded with [html:Name|Title|Height]:
// the script is only loaded when this wisdom actually embeds such a page.
if (str_contains($wisdomText, 'data-autoheight="true"')) {
    $this->registerJsFile('/js/htmlEmbed.js', WebView::POSITION_HEAD, ['defer' => true]);
}

// Only real formulas: $$...$$, \[...\], \(...\) or $x$ (no space after the opening or before the
// closing $), so a price like "5 $" does not load MathJax.
$needsMathJax = preg_match('/\$\$|\\\\\[|\\\\\(|\$[^\s$][^$\n]*?(?<!\s)\$/', $wisdomText) === 1;

// Wenn ja, registrieren wir das MathJax-Skript für diese Seite
if ($needsMathJax) {
// 1. External MathJax script to render LaTeX formulas within the markdown content.
// In Yii3, the position is passed as the second argument!
// 1. Zuerst deine lokale Konfigurationsdatei laden
// Der Pfad beginnt mit '/', was auf dein Web-Stammverzeichnis (public) verweist


// 1. Config direkt als String in den <head> schreiben
$mathJaxConfig = <<<'JS'
window.MathJax = {
  tex: {
    inlineMath: [['$', '$'], ['\\(', '\\)']],
    displayMath: [['$$', '$$'], ['\\[', '\\]']]
  }
}
JS;

$this->registerJs($mathJaxConfig, WebView::POSITION_HEAD);

// 2. Self-hosted MathJax (no request to a CDN, so no consent needed). SVG output needs no font files.
$this->registerJsFile(
    '/js/mathjax/tex-svg.js',
    WebView::POSITION_HEAD,

    [
        'async' => true,
        'id' => 'mathjax-script'
    ]
);


}


?>