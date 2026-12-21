<?php

declare(strict_types=1);

namespace Tests\Unit\Middleware\Psr15;

use Neucore\Entity\App;
use Neucore\Factory\RepositoryFactory;
use Neucore\Middleware\Psr15\AppRequestCount;
use Neucore\Service\AppAuth;
use Neucore\Util\Crypto;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Tests\Helper;
use Tests\RequestFactory;
use Tests\RequestHandler;

class AppRequestCountTest extends TestCase
{
    private int $appId;

    private RepositoryFactory $repoFactory;

    private AppRequestCount $middleware;

    protected function setUp(): void
    {
        $helper = new Helper();
        $helper->emptyDb();
        $om = $helper->getObjectManager();

        $hash = password_hash('secret', Crypto::PASSWORD_HASH, Crypto::PASSWORD_HASH_OPTIONS);
        $app = (new App())->setName('Test app')->setSecret($hash);
        $om->persist($app);
        $om->flush();

        $this->appId = $app->getId();
        $this->repoFactory = new RepositoryFactory($om, null);
        $this->middleware = new AppRequestCount(new AppAuth($this->repoFactory, $om), $this->repoFactory, $om);
    }

    public function testProcess()
    {
        $request = RequestFactory::createRequest();
        $request = $request->withHeader('Authorization', 'Bearer ' . base64_encode($this->appId . ':secret'));

        $this->middleware->process($request, new RequestHandler());
        $this->middleware->process($request, new RequestHandler());

        $requests = $this->repoFactory->getAppRequestsRepository()->findBy([]);
        $this->assertSame(1, count($requests));
        $this->assertSame($this->appId, $requests[0]->getApp()->getId());
        $this->assertSame((int) date('Y'), $requests[0]->getYear());
        $this->assertSame((int) date('m'), $requests[0]->getMonth());
        $this->assertSame((int) date('d'), $requests[0]->getDayOfMonth());
        $this->assertSame(2, $requests[0]->getCount());
    }

    public function testProcessDoesNotCountErrorResponses()
    {
        $request = RequestFactory::createRequest();
        $request = $request->withHeader('Authorization', 'Bearer ' . base64_encode($this->appId . ':secret'));

        $handler = new class extends RequestHandler {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new ResponseFactory())->createResponse(403);
            }
        };

        $this->middleware->process($request, $handler);
        $this->middleware->process($request, $handler);

        $requests = $this->repoFactory->getAppRequestsRepository()->findBy([]);
        $this->assertSame(0, count($requests));
    }

    public function testProcessCountsRedirectResponses()
    {
        $request = RequestFactory::createRequest();
        $request = $request->withHeader('Authorization', 'Bearer ' . base64_encode($this->appId . ':secret'));

        $handler = new class extends RequestHandler {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new ResponseFactory())->createResponse(302);
            }
        };

        $this->middleware->process($request, $handler);

        $requests = $this->repoFactory->getAppRequestsRepository()->findBy([]);
        $this->assertSame(1, count($requests));
        $this->assertSame(1, $requests[0]->getCount());
    }
}
