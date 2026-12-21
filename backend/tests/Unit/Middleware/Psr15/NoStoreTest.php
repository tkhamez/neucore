<?php

declare(strict_types=1);

namespace Tests\Unit\Middleware\Psr15;

use Neucore\Controller\App\ApplicationController;
use Neucore\Controller\App\CharController as AppCharController;
use Neucore\Controller\App\EsiController as AppEsiController;
use Neucore\Controller\User\AuthController;
use Neucore\Controller\User\CharacterController;
use Neucore\Controller\User\EsiController as UserEsiController;
use Neucore\Middleware\Psr15\NoStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\CallableResolver;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Routing\Route;
use Slim\Routing\RouteContext;
use Tests\RequestFactory;
use Tests\RequestHandler;

class NoStoreTest extends TestCase
{
    #[Test]
    public function addsNoStoreToFrontendApiResponse(): void
    {
        $request = $this->createRequest('/api/user/character/show', [CharacterController::class, 'show']);

        $response = (new NoStore())->process($request, new RequestHandler());

        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function addsNoStoreToFrontendApiResponseWithoutMatchedRoute(): void
    {
        $request = $this->createRequest('/api/user/character/show');

        $response = (new NoStore())->process($request, new RequestHandler());

        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    /**
     * @param array{class-string, string} $callable
     */
    #[Test]
    #[DataProvider('userEsiProxyRouteProvider')]
    public function skipsUserEsiProxyRoutes(array $callable, string $path): void
    {
        $request = $this->createRequest($path, $callable);

        $response = (new NoStore())->process($request, new RequestHandler());

        self::assertFalse($response->hasHeader('Cache-Control'));
    }

    /**
     * @param array{class-string, string} $callable
     */
    #[Test]
    #[DataProvider('tokenEndpointProvider')]
    public function addsNoStoreToTokenEndpoints(array $callable, string $path): void
    {
        $request = $this->createRequest($path, $callable);

        $response = (new NoStore())->process($request, new RequestHandler());

        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    /**
     * @param array{class-string, string} $callable
     */
    #[Test]
    #[DataProvider('cacheableAppRouteProvider')]
    public function skipsOtherAppApiRoutes(array $callable, string $path): void
    {
        $request = $this->createRequest($path, $callable);

        $response = (new NoStore())->process($request, new RequestHandler());

        self::assertFalse($response->hasHeader('Cache-Control'));
    }

    #[Test]
    public function skipsNonApiRequests(): void
    {
        $request = $this->createRequest('/login/test', [AuthController::class, 'login']);

        $response = (new NoStore())->process($request, new RequestHandler());

        self::assertFalse($response->hasHeader('Cache-Control'));
    }

    /**
     * @return iterable<string, array{array{class-string, string}, string}>
     */
    public static function userEsiProxyRouteProvider(): iterable
    {
        yield 'user ESI GET' => [[UserEsiController::class, 'request'], '/api/user/esi/request'];
        yield 'user ESI POST' => [[UserEsiController::class, 'requestPost'], '/api/user/esi/request'];
    }

    /**
     * @return iterable<string, array{array{class-string, string}, string}>
     */
    public static function tokenEndpointProvider(): iterable
    {
        yield 'access token' => [
            [AppEsiController::class, 'accessToken'],
            '/api/app/v1/esi/access-token/123',
        ];
        yield 'EVE login token data' => [
            [AppEsiController::class, 'eveLoginTokenData'],
            '/api/app/v1/esi/eve-login/x/token-data',
        ];
    }

    /**
     * @return iterable<string, array{array{class-string, string}, string}>
     */
    public static function cacheableAppRouteProvider(): iterable
    {
        yield 'application info' => [[ApplicationController::class, 'showV1'], '/api/app/v1/show'];
        yield 'character data' => [[AppCharController::class, 'charactersV1'], '/api/app/v1/characters/123'];
        yield 'app ESI proxy' => [[AppEsiController::class, 'esiV1'], '/api/app/v1/esi/status'];
        yield 'EVE login characters' => [
            [AppEsiController::class, 'eveLoginCharacters'],
            '/api/app/v1/esi/eve-login/x/characters',
        ];
    }

    /**
     * @param array{class-string, string}|null $callable
     */
    private function createRequest(string $path, ?array $callable = null): ServerRequestInterface
    {
        $request = RequestFactory::createRequest('GET', $path);
        if ($callable !== null) {
            $route = new Route(
                ['GET'],
                $path,
                $callable,
                new ResponseFactory(),
                new CallableResolver(),
            );
            $request = $request->withAttribute(RouteContext::ROUTE, $route);
        }

        return $request;
    }
}
