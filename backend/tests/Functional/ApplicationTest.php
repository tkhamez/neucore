<?php

namespace Functional;

use Neucore\Application;
use PHPUnit\Framework\TestCase;
use Tests\RequestFactory;

class ApplicationTest extends TestCase
{
    public function testRunWebApp()
    {
        $app = new Application();
        $app->loadSettings(true);
        $request = RequestFactory::createRequest('POST', '/api/user/auth/logout')
            ->withHeader('Host', 'localhost');

        ob_start();
        $app->runWebApp($request);
        $content = (string) ob_get_clean();

        self::assertSame('', $content);

        $app->shutdown();
    }
}
