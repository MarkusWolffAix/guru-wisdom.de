<?php

declare(strict_types=1);

use App\Web\NotFound\NotFoundHandler;
use App\Web\Shared\CacheControlMiddleware;
use App\Web\Shared\LocaleMiddleware;
use App\Web\Shared\SecurityHeadersMiddleware;
use Yiisoft\DataResponse\Middleware\FormatDataResponse;
use Yiisoft\Definitions\DynamicReference;
use Yiisoft\Definitions\Reference;
use Yiisoft\ErrorHandler\Middleware\ErrorCatcher;
use Yiisoft\Input\Http\HydratorAttributeParametersResolver;
use Yiisoft\Input\Http\RequestInputParametersResolver;
use Yiisoft\Middleware\Dispatcher\CompositeParametersResolver;
use Yiisoft\Middleware\Dispatcher\MiddlewareDispatcher;
use Yiisoft\Middleware\Dispatcher\ParametersResolverInterface;
use Yiisoft\RequestProvider\RequestCatcherMiddleware;
use Yiisoft\Router\Middleware\Router;
use Yiisoft\Translator\TranslatorInterface;
use Yiisoft\Yii\Http\Application;

/** @var array $params */

return [
    Application::class => [
        '__construct()' => [
            'dispatcher' => DynamicReference::to([
                'class' => MiddlewareDispatcher::class,
                'withMiddlewares()' => [
                    [
                        SecurityHeadersMiddleware::class, // outermost, so error pages get the headers too
                        CacheControlMiddleware::class, // outside ErrorCatcher, so 404/500 get no-store
                        ErrorCatcher::class,
                        // No SessionMiddleware/CsrfTokenMiddleware: the site has no forms, and a session
                        // cookie on every page would stop Cloudflare from caching the HTML.
                        // Add both back (and CsrfViewInjection in config/common/params.php) if a form is added.
                        LocaleMiddleware::class,
                        FormatDataResponse::class,
                        RequestCatcherMiddleware::class,
                        Router::class,
                    ],
                ],
            ]),
            'fallbackHandler' => Reference::to(NotFoundHandler::class),
        ],
    ],

    LocaleMiddleware::class => [
        '__construct()' => [
            'translator' => Reference::to(TranslatorInterface::class),
            'params' => $params,
        ],
    ],

    ParametersResolverInterface::class => [
        'class' => CompositeParametersResolver::class,
        '__construct()' => [
            Reference::to(HydratorAttributeParametersResolver::class),
            Reference::to(RequestInputParametersResolver::class),
        ],
    ],
];
