<?php

declare(strict_types=1);

use App\Web\Contact\Action as ContactAction;
use App\Web\Hit\Action as HitAction;
use App\Web\Imprint\Action as ImprintAction;
use App\Web\Privacy\Action as PrivacyAction;
use App\Web\Robots\Action as RobotsAction;
use App\Web\Sitemap\Action as SitemapAction;
use App\Web\WordsOfWisdom\Action as WordsOfWisdomAction;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\Route;

return [
    // --- Standard-Routen (Englische Pfade & neutrale Namen) ---
    // ✉️ Contact
    Route::get('/contact')
        ->name('contact')
        ->action([ContactAction::class, 'handle']),

    // ⚖️ Legal Notice (Impressum)
    Route::get('/imprint')
        ->name('imprint')
        ->action([ImprintAction::class, 'handle']),

    // 🛡️ Privacy 
    Route::get('/privacy')
        ->name('privacy')
        ->action([PrivacyAction::class, 'handle']),

    // 🔍 SEO: dynamic per domain (replaces the static public/sitemap.xml and public/robots.txt)
    Route::get('/sitemap.xml')
        ->name('sitemap')
        ->action([SitemapAction::class, 'handle']),

    Route::get('/robots.txt')
        ->name('robots')
        ->action([RobotsAction::class, 'handle']),

    // 📊 Reader count: invisible 1x1 image on every wisdom page, never cached (see App\Web\Hit\Action)
    Route::get('/hit/{id:\w+}')
        ->name('hit')
        ->action([HitAction::class, 'handle']),

    // 📜 Overview of all words of wisdom (Index)
    Route::get('/')
        ->name('wordsofwisdom.index')
        ->action([WordsOfWisdomAction::class, 'handle']),

    // --- 301 SEO-Redirects old Path ---
    // --- 301 Permanent SEO Redirects (Legacy German URLs -> New Canonical English URLs) ---
    // Redirects added: 2026-11-02. Retain for at least 12 months, removable from 2027-11-02.
    // This gives Googlebot time to consolidate index signals and transfer full link equity.
    // Each entry names the date and the commit of the rename.

    // ✉️ Contact (alt -> neu)
    // Renamed: 2026-11-02, commit c001137
    Route::get('/kontakt')
        ->action(static fn (ResponseFactoryInterface $rf): ResponseInterface => $rf->createResponse(301)->withHeader('Location', '/contact')),

    // ⚖️ Legal Notice (alt -> neu)
    // Renamed: 2026-11-02, commit c001137
    Route::get('/impressum')
        ->action(static fn (ResponseFactoryInterface $rf): ResponseInterface => $rf->createResponse(301)->withHeader('Location', '/imprint')),

    // 🛡️ Privacy Policy (alt -> neu)
    // Renamed: 2026-11-02, commit c001137
    Route::get('/datenschutz')
        ->action(static fn (ResponseFactoryInterface $rf): ResponseInterface => $rf->createResponse(301)->withHeader('Location', '/privacy')),

    // 📜 Renamed wisdoms (old ID -> new ID)
    // Redirects added: 2026-12-29. Retain for at least 12 months, removable from 2027-12-29.
    // Each entry names the date and the commit of the rename.

    // Renamed: 2026-05-15, commit d6b875e
    Route::get('/Ascension')
        ->action(static fn (ResponseFactoryInterface $rf): ResponseInterface => $rf->createResponse(301)->withHeader('Location', '/AscensionDay')),

    // Renamed: 2026-05-17, commit f2fac7e
    Route::get('/Nun')
        ->action(static fn (ResponseFactoryInterface $rf): ResponseInterface => $rf->createResponse(301)->withHeader('Location', '/NunOrigin')),

    // Renamed: 2026-12-29, commit: see git log --follow public/wisdoms/VataPittaBalance.md
    Route::get('/VataPittaMasterplan')
        ->action(static fn (ResponseFactoryInterface $rf): ResponseInterface => $rf->createResponse(301)->withHeader('Location', '/VataPittaBalance')),

    // 🔍 Detailed view of ONE specific word of wisdom (Muss ganz unten bleiben!)
    Route::get('/{id:[\w-]+}')
        ->name('wordsofwisdom.view')
        ->action([WordsOfWisdomAction::class, 'handle']),
];

