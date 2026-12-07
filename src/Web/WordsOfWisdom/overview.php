<?php

declare(strict_types=1);

use Yiisoft\Html\Html; 
use Yiisoft\View\WebView;

/** @var \Yiisoft\View\WebView $this */
/** @var array $wisdoms */
/** @var array<string, string> $categoryLabels Display name per category value, built by CategoryLabelService. */
/** @var string      $currentUrl     The dynamic absolute URL from request. */

$ogImageUrl = $currentUrl . 'images/logo/GuruWisdom.png';
$finalAuthor = 'Markus Wolff & Team';
$finalPublisher = 'GURU Wisdom';
$title = 'Archiv der Weisheiten';
$description = 'Entdecke auf Guru-Wisdom tiefgründige Weisheiten. Lass dich inspirieren und finde neue Perspektiven für dein Leben.';

$this->registerMeta(['property' => 'og:title', 'content' => $title], 'og:title');
$this->registerMeta(['property' => 'og:description', 'content' => $description], 'og:description');
$this->registerMeta(['property' => 'og:image', 'content' => $ogImageUrl], 'og:image');
$this->registerMeta(['property' => 'og:url', 'content' => $currentUrl], 'og:url');
$this->registerMeta(['property' => 'og:type', 'content' => 'article'], 'og:type'); 

$this->registerMeta(['name' => 'description', 'content' => $description], 'description');
$this->registerMeta(['name' => 'keywords', 'content' => 'Weisheiten, Zitate, Inspiration, Philosophie, Spiritualität, Nordische Mythologie, Guru-Wisdom'], 'keywords');
$this->registerMeta(['name' => 'author', 'content' => $finalAuthor], 'author');
$this->registerMeta(['name' => 'robots', 'content' => 'index, follow'], 'robots');

$this->registerMeta(['name' => 'twitter:card', 'content' => 'summary_large_image'], 'twitter:card');
$this->registerMeta(['name' => 'twitter:title', 'content' => $title], 'twitter:title');
$this->registerMeta(['name' => 'twitter:description', 'content' => $description], 'twitter:description');
$this->registerMeta(['name' => 'twitter:image', 'content' => $ogImageUrl], 'twitter:image');

$this->registerLinkTag(Html::link($currentUrl, ['rel' => 'canonical']));

$this->registerMeta(['name' => 'theme-color', 'content' => '#ffffff'], 'theme-color');

$schemaData = [
    '@context' => 'https://schema.org',
    '@type' => 'CollectionPage',
    'headline' => $title,
    'description' => $description,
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
    'url' => $currentUrl
];

// The archive changes with every new wisdom: dateModified = date of the newest published one
$newestTs = null;
foreach ($wisdoms as $wisdom) {
    if (!empty($wisdom['draft']) || !empty($wisdom['scheduled']) || empty($wisdom['date'])) {
        continue;
    }
    $ts = strtotime((string)$wisdom['date']);
    if ($ts !== false && ($newestTs === null || $ts > $newestTs)) {
        $newestTs = $ts;
    }
}
if ($newestTs !== null) {
    $schemaData['dateModified'] = date('c', $newestTs);
}

// JSON_HEX_TAG and JSON_HEX_AMP escape < > &, so a "</script>" in a title cannot end the script block
$jsonLd = json_encode($schemaData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

$this->setTitle($title);
?>

    <script type="application/ld+json"><?= $jsonLd ?></script>

<!-- flex-column zwingt die Elemente IMMER untereinander. flex-md-row wurde entfernt. -->
    <div class="container d-flex flex-column align-items-center justify-content-center">
        
        <!-- mb-3 gibt dem Bild einen schönen Abstand nach unten zum Text. Alle me-md-... Klassen sind weg. -->
        <!-- <div class="eye-container mb-3" style="max-width: 250px;">
            <h2 class="text-center mb-2">Das Auge der Erkenntnis wach</h2>
            <img src="/images/icons/gurueye.webp" alt="Das wachende Auge der Erkenntnis" class="img-fluid">
        </div>
-->
            <!-- Das Auge der Erkenntnis: Jetzt in einem eigenen Container mit max-width, damit es nicht zu riesig wird. -->        
        <!-- text-center gilt jetzt für alle Geräte. text-md-start wurde entfernt. -->
        <div class="handwritten-text text-center">
            <h2 class="display-4 fw-bold mb-2">Willkommen bei Guru Wisdom </h2> <h3> Archiv der Weisheiten</h3>

        </div>

    </div>

<!-- Die Schriftrolle: Der magische Container -->
<section class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            
            <!-- Der Schriftrollen-Hintergrund (Transparent durch CSS gesteuert) -->
            <div class="mystic-scroll-bg p-2 shadow-lg">
                
                <!-- Mystischer Hoch-Button (Gradient-Stil) -->
                <button id="scrollUpBtn" class="mystic-scroll-bar w-100 mb-2" aria-label="Zurück in die Vergangenheit">
                    <svg viewBox="0 0 24 24" width="40" height="20" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M 4 16 Q 12 4 20 16"></path>
                    </svg>
                </button>

                <!-- Scroll-Container: Zeigt durch CSS max-height nur 3 Karten gleichzeitig -->
                <div class="wisdom-scroll-area" id="wisdomContainer">
                    <?php $index = 0; ?>
                    <?php foreach ($wisdoms as $wisdom): ?>
                        <?php 
                            $isTopElement = ($index < 3);
                            $imagePriority = $isTopElement ? 'fetchpriority="high"' : 'loading="lazy"';
                            $id = $wisdom['id'] ?? $wisdom['slug'];
                            $wisdomTitle = $wisdom['title'] ?? 'Unbekannte Weisheit';
                            $subtitle = $wisdom['subtitle'] ?? '';
                            $tags = (array)($wisdom['tags'] ?? []);
                            $categories = (array)($wisdom['categories'] ?? []);
                            $category = (string)($categories[0] ?? 'Allgemein');

                            $imageName = !empty($wisdom['image']) ? $wisdom['image'] : 'Urd';
                            $imagePathWebp = "https://media.guru-wisdom.de/images/thumb/{$id}.webp";
                            $imagePathJpg = "https://media.guru-wisdom.de/images/{$id}.jpg";
                        ?>

                        <div class="card wisdom-card  wisdom-card-link p-3 shadow-sm border-0 mb-1" data-category="<?= htmlspecialchars((string)$category) ?>">
                            
                            <!-- Anklickbarer Bereich: Bild links, Text rechts -->
                            <a href="<?= htmlspecialchars((string)$id) ?>" class="wisdom-clickable-area text-decoration-none d-flex flex-row align-items-center">
                                
                                <!-- Vorschaubild (Links, Wächter-Container) -->
                            <div class="wisdom-thumb-container me-4">
                                    <picture class="wisdom-picture">
                                        <source srcset="<?= $imagePathWebp ?>" type="image/webp">
                                        <img src="<?= $imagePathJpg ?>" 
                                             alt="<?= htmlspecialchars((string)$wisdomTitle) ?>" 
                                             class="wisdom-thumb-img" 
                                             <?= $imagePriority ?>
                                             
                                             decoding="async">
                                    </picture>
                                </div>
                                
                                <!-- Text-Inhalt (Rechts daneben) -->
                                <div class="wisdom-text-container flex-grow-1 text-start">
                                    <h3 class="card-title h5 fw-bold mb-2 text-dark">
                                        <?php if (!empty($wisdom['draft'])): ?><span class="badge bg-warning text-dark me-2">Entwurf</span><?php endif; ?>
                                        <?php if (!empty($wisdom['scheduled'])): ?><span class="badge bg-info text-dark me-2">Geplant: <?= htmlspecialchars(date('d.m.Y', (int)strtotime((string)$wisdom['date']))) ?></span><?php endif; ?>
                                        <?= htmlspecialchars((string)$wisdomTitle) ?>
                                    </h3>
                                    <p class="card-text text-muted mb-0 small">
                                        <?= htmlspecialchars((string)$subtitle) ?>
                                    </p>
                                </div>
                            </a>

                            <!-- Unterer Bereich: Kategorie & Tags getrennt -->
                            <div class="wisdom-tags-area mt-3 pt-2 mb-0 border-top">
                                
                                <!-- Zeile 1: Die Hauptkategorie -->
                                <div class="mb-2">
                                    <div class="d-flex flex-wrap justify-content-start gap-1">
                                    <?php foreach ($categories as $category): ?>
                                        <span class="badge bg-secondary text-light px-2 py-1" style="font-size: 0.75rem;">
                                            <?= htmlspecialchars((string)($categoryLabels[$category] ?? $category)) ?>
                                        </span>
                                    <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- Zeile 2: Die Tags -->
                                <div class="d-flex flex-wrap justify-content-start gap-1">
                                    <?php foreach ($tags as $tag): ?>
                                        <span class="badge bg-light text-dark border-0 shadow-sm" style="font-size: 0.75rem;">
                                            <?= htmlspecialchars((string)$tag) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                                
                            </div>
                        </div> <!-- WICHTIG: Das schließt die einzelne Karte -->
                        <?php $index++; ?>
                    <?php endforeach; ?> <!-- WICHTIG: Das beendet die PHP-Schleife -->
                </div> <!-- WICHTIG: Das schließt den gesamten Scroll-Container -->

                <!-- Mystischer Runter-Button (Wieder an der richtigen Stelle!) -->
                <button id="scrollDownBtn" class="mystic-scroll-bar w-100 mt-2" aria-label="Weiter in die Zukunft">
                    <svg viewBox="0 0 24 24" width="40" height="20" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M 4 8 Q 12 20 20 8"></path>
                    </svg>
                </button>

            </div>
        </div>
    </div>
</section>

<!-- Offcanvas für Tags (wird durch den Button oben ausgelöst) -->
<div class="offcanvas offcanvas-bottom" tabindex="-1" id="tagOffcanvas" aria-labelledby="tagOffcanvasLabel" style="height: 50vh;">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title" id="tagOffcanvasLabel">Tiefer filtern (Tags)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body">
        <div id="tagCloud" class="d-flex flex-wrap justify-content-center gap-2">
            <!-- Wird dynamisch befüllt oder manuell ergänzt -->
            <p class="text-muted small">Wähle ein Thema, um die Suche zu verfeinern.</p>
        </div>
    </div>
</div>