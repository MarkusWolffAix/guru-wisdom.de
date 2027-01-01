<?php

declare(strict_types=1);

namespace App\Web\WordsOfWisdom;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Router\CurrentRoute;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;
use App\Service\CategoryLabelService;
use App\Service\GuruWisdomService;
use App\Service\SitemapBuilder;
use App\Service\SpeechAvailabilityService;
use App\Service\WisdomCacheService;
use App\Web\NotFound\NotFoundHandler;


/**
 * Handles the web requests for the "Words of Wisdom" detail page.
 * This action loads the data for a specific wisdom (including text, 
 * image, audio, and navigation) and renders it using the corresponding view template.
 */
final class Action implements RequestHandlerInterface
{
    /**
     * @var WebViewRenderer The renderer for the view templates.
     */
    private WebViewRenderer $viewRenderer;

    /**
     * Initializes the Action class.
     *
     * @param WebViewRenderer $viewRenderer Component for rendering the HTML output.
     * @param CurrentRoute    $currentRoute Represents the currently matched route and its parameters.
     * @param GuruWisdomService  $guruWisdom   Helper class for accessing the parsed wisdom data.
     * @param WisdomCacheService $wisdomCache  Service für die performante Navigation.
     * @param CategoryLabelService $categoryLabels Liefert die Anzeigenamen der Kategorien je Sprache.
     * @param SpeechAvailabilityService $speechAvailability Tells whether a spoken recording exists.
     */
    public function __construct(
        WebViewRenderer $viewRenderer, 
        private CurrentRoute $currentRoute, 
        private GuruWisdomService $guruWisdom,
        private WisdomCacheService $wisdomCache,
        private NotFoundHandler $notFoundHandler,
        private CategoryLabelService $categoryLabels,
        private ResponseFactoryInterface $responseFactory,
        private SpeechAvailabilityService $speechAvailability
    ) {
        // Set the view path to the current directory of this class
        $this->viewRenderer = $viewRenderer->withViewPath(__DIR__);
    }

    /**
     * Absolute canonical URL of the requested page (https, no www, no query string).
     */
    private static function canonicalUrl(ServerRequestInterface $request): string
    {
        $uri = $request->getUri();

        return SitemapBuilder::canonicalUrl($uri->getHost(), $uri->getPath(), $uri->getScheme(), $uri->getPort());
    }

    /**
     * Processes the incoming server request and returns an HTTP response.
     *
     * Extracts the ID from the current route, sanitizes it, and loads the 
     * corresponding media and text data. These parameters are then passed 
     * to the template and rendered.
     *
     * @param ServerRequestInterface $request The incoming HTTP request.
     * @return ResponseInterface The rendered HTML response including the layout.
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var string|null $id */
        $id = $this->currentRoute->getArgument('id');

        $locale = (string) $request->getAttribute('current_locale', 'de');

        // 1. STARTSEITE: Wenn KEINE ID übergeben wurde, zeigen wir die Übersicht (Schriftrolle)
        if ($id === null) {
            // Nachher:
	    // Drafts (dev only) come first in the overview, then the published wisdoms
	    $allWisdoms = WisdomCacheService::draftsFirst($this->wisdomCache->getSortedWisdoms($locale));
	    
            $viewName = ($locale === 'en') ? 'en/overview' : 'overview';

            return $this->viewRenderer
                ->withLayout('@src/Web/Shared/Layout/Main/layout') // Force path to layout
                ->render($viewName, [
                    'currentUrl'  => self::canonicalUrl($request),
                    'wisdoms' => $allWisdoms,
                    'categoryLabels' => $this->categoryLabels->labelsFor($allWisdoms, $locale),
                ]); 
        }

        // 2. DETAILSEITE: Wenn eine ID da ist -> Validierung! (Ist sie im Archiv?)
        $isValid = false;
        $scheduledFor = null;
        $allWisdoms = $this->wisdomCache->getSortedWisdoms($locale);
        foreach ($allWisdoms as $wisdom) {
            if ($wisdom['slug'] === $id) {
                $isValid = true;
                // Only dev gets scheduled wisdoms in the list (see WisdomCacheService::applySchedule())
                $scheduledFor = !empty($wisdom['scheduled']) ? (string)$wisdom['date'] : null;
                break;
            }
        }

        // 3. 404 NotFound
        if (!$isValid) {
            // Wir übergeben den Request direkt an den NotFoundHandler.
            // Dieser kümmert sich um den 404 HTTP-Header und das Design-Template.
            return $this->notFoundHandler->handle($request);
        }

        // The route pattern also matches a path with a trailing line break ("/Id%0A"), because "$" in the
        // route regex matches before a final "\n". Send such variants to the one clean URL instead of
        // serving the page under a second address with that address as canonical.
        if ($request->getUri()->getPath() !== '/' . $id) {
            return $this->responseFactory->createResponse(301)->withHeader('Location', '/' . $id);
        }



        // 4. DATEN LADEN: Ab hier ist absolut garantiert, dass $id ein gültiger String ist.
        $wisdomData = $this->guruWisdom->parseFile($id,$locale);
        $image      = $this->guruWisdom->getImageHtml($id,$locale);
        $audio      = GuruWisdomService::hasAudio($wisdomData) ? $this->guruWisdom->getAudioHtml($id, $locale) : '';
        $speechButton = $this->speechAvailability->exists(GuruWisdomService::getSpeechUrl($id, $locale))
            ? $this->guruWisdom->getSpeechButtonHtml($id, $locale)
            : '';
        $speechBar    = $speechButton === '' ? '' : $this->guruWisdom->getSpeechBarHtml($locale);

        // Navigation (Neuere / Ältere Weisheit für die Pfeile)
        $neighbors = $this->wisdomCache->getNeighbors($id,$locale);
        $newerWisdom = $neighbors['newer'];
        $olderWisdom = $neighbors['older'];

        // Metadaten und Tags bereinigen
        $tags = $wisdomData['tags'] ?? [];
        $categories = $wisdomData['categories'] ?? [];
        
        $cleanTags = array_map(static fn (mixed $tag): string => (string)$tag, (array)$tags);

        $cleanCategories = array_map(function ($cat) use ($locale) {
            return 'Category ' . $this->categoryLabels->label((string)$cat, $locale);
        }, (array)$categories);
        
        $keywordsArray = array_unique(array_merge($cleanTags, $cleanCategories));
        $keywords = implode(', ', $keywordsArray);

        // 5. RENDERN DER EINZELNEN WEISHEIT
	$viewName = ($locale === 'en') ? 'en/template' : 'template';
        return $this->viewRenderer
            ->withLayout('@src/Web/Shared/Layout/Main/layout') // Force path to layout
            ->render($viewName, [
                'id'          => $id, 
                'isDraft'     => (bool)($wisdomData['draft'] ?? false),
                'scheduledFor' => $scheduledFor,
                'wisdomText'  => GuruWisdomService::addSpeechToText((string)($wisdomData['htmloutput'] ?? ''), $speechButton, $speechBar),
                'speechButton' => $speechButton,
                'speechBar'   => $speechBar,
                'title'       => $wisdomData['title'] ?? 'No Title',
                'subtitle'    => $wisdomData['subtitle'] ?? '',
                'description' => $wisdomData['description'] ?? '',
                'keywords'    => $keywords,
                'image'       => $image, 
                'audio'       => $audio,
                'prevId'      => $olderWisdom['slug'] ?? null,
                'nextId'      => $newerWisdom['slug'] ?? null,
                'currentUrl'  => self::canonicalUrl($request), 
                'datePublished' => $wisdomData['date'] ?? null,
                'publisherName' => $wisdomData['publisher'] ?? null,
                'authorName'    => $wisdomData['author'] ?? null, 
            ]); 
    }
}   
