<?php

declare(strict_types=1);

namespace Neucore\Middleware\Psr15;

use Neucore\Controller\App\EsiController as AppEsiController;
use Neucore\Controller\User\EsiController as UserEsiController;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Routing\Route;
use Slim\Routing\RouteContext;

/**
 * Adds `Cache-Control: no-store` to responses that must not be cached.
 *
 * Frontend API (/api/user): session-bound JSON responses must not end up in
 * browser or shared caches, so all responses get no-store. Responses of the
 * user ESI proxy route are excluded: ESI sends its own cache headers.
 * This makes it independent of the `session.cache_limiter=nocache` setting.
 *
 * App API (/api/app): responses may be cached, only the endpoints that deliver
 * EVE tokens get no-store.
 *
 * Requires the matched route as request attribute, so this middleware must be
 * registered before the routing middleware in Application::addMiddleware()
 * (middleware added earlier is executed later).
 */
class NoStore implements MiddlewareInterface
{
    /**
     * App API endpoints that deliver EVE tokens and must not be cached.
     *
     * @var list<array{class-string, string}>
     */
    private const NO_STORE_APP_ROUTES = [
        [AppEsiController::class, 'accessToken'],
        [AppEsiController::class, 'eveLoginTokenData'],
    ];

    /**
     * User ESI proxy routes whose responses carry their own cache headers.
     *
     * @var list<array{class-string, string}>
     */
    private const USER_ESI_PROXY_ROUTES = [
        [UserEsiController::class, 'request'],
        [UserEsiController::class, 'requestPost'],
    ];

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $response = $handler->handle($request);

        $route = $request->getAttribute(RouteContext::ROUTE);
        $callable = $route instanceof Route ? $route->getCallable() : null;

        $path = $request->getUri()->getPath();
        if (str_starts_with($path, '/api/user/')) {
            if (in_array($callable, self::USER_ESI_PROXY_ROUTES, true)) {
                return $response;
            }

            return $response->withHeader('Cache-Control', 'no-store');
        }

        if (str_starts_with($path, '/api/app/') && in_array($callable, self::NO_STORE_APP_ROUTES, true)) {
            return $response->withHeader('Cache-Control', 'no-store');
        }

        return $response;
    }
}
