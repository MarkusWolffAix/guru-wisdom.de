<?php

declare(strict_types=1);

namespace App\Web\Shared;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Aliases\Aliases;
use Yiisoft\Translator\TranslatorInterface;

final class LocaleMiddleware implements MiddlewareInterface
{
    /** @param array<string, mixed> $params */
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly array $params,
        private readonly LanguageSwitchHolder $languageSwitch,
        private readonly Aliases $aliases,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $multilingual = $this->params['multilingual'] ?? null;
        /** @var array<string, mixed> $multilingual */
        $multilingual = is_array($multilingual) ? $multilingual : [];
        $defaultLocale = $multilingual['default_locale'] ?? null;
        $defaultLocale = is_string($defaultLocale) ? $defaultLocale : 'de';
        $locales = $multilingual['locales'] ?? null;
        $available = is_array($locales) ? ($locales['available'] ?? null) : null;
        $available = is_array($available) ? $available : ['de', 'en'];
        $domainToLocale = $multilingual['domain_to_locale'] ?? null;
        $domainToLocale = is_array($domainToLocale) ? $domainToLocale : [];

        // Strip optional port from host header (e.g. localhost:8080 -> localhost)
        $rawHost = $request->getUri()->getHost();
        $host = (string) strtok($rawHost, ':');

        // 1. Exact domain resolution with fallback to default locale
        $mapped = $domainToLocale[$host] ?? null;
        $locale = is_string($mapped) ? $mapped : $defaultLocale;

        // 2. Query parameter override (strictly when explicitly enabled)
        if (!empty($multilingual['allow_query_override'])) {
            $queryParams = $request->getQueryParams();
            $lang = $queryParams['lang'] ?? null;
            if (is_string($lang) && in_array($lang, $available, true)) {
                $locale = $lang;
            }
        }

        // Apply locale globally to the translator
        $this->translator->setLocale($locale);

        // Enrich the request attributes for actions, layout, and view templates
        $request = $request
            ->withAttribute('current_locale', $locale)
            ->withAttribute('enable_lang_support_button', (bool) ($multilingual['enable_lang_support_button'] ?? false));

        $uri = $request->getUri();
        $this->languageSwitch->set(LanguageSwitcherHelper::build(
            $multilingual,
            $uri->getHost(),
            $uri->getPath(),
            $uri->getQuery(),
            $uri->getScheme(),
            $this->aliases->get('@public/wisdoms'),
            $locale,
            $uri->getPort(),
        ));

        return $handler->handle($request);
    }
}
