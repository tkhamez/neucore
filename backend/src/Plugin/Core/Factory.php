<?php

declare(strict_types=1);

namespace Neucore\Plugin\Core;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\Config;
use Neucore\Service\PluginLoader;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Yaml\Parser;

class Factory implements FactoryInterface
{
    private PluginLoader $pluginLoader;

    private ServiceAccountProvider $serviceAccountProvider;

    public function __construct(
        private readonly EsiClient $esiClient,
        private readonly Account $account,
        private readonly Data $data,
        RepositoryFactory $repositoryFactory,
        Config $config,
        LoggerInterface $log,
    ) {
        $this->pluginLoader = new PluginLoader(
            $log,
            $repositoryFactory,
            $config,
            $this->createSymfonyYamlParser(),
            $this,
        );
        $this->serviceAccountProvider = new ServiceAccountProvider($repositoryFactory, $this->pluginLoader);
    }

    /**
     * Used by the container to provide the PluginLoader to other services.
     */
    public function getPluginLoader(): PluginLoader
    {
        return $this->pluginLoader;
    }

    public function createHttpClient(string $userAgent = ''): ClientInterface
    {
        $headers = [];

        if (!empty($userAgent)) {
            $headers = [
                'User-Agent' => $userAgent,
            ];
        }

        return new Client([
            'headers' => $headers,
        ]);
    }

    /**
     * @param array<string, string> $headers
     */
    public function createHttpRequest(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
    ): RequestInterface {
        return new Request($method, $url, $headers, $body);
    }

    public function createSymfonyYamlParser(): Parser
    {
        return new Parser();
    }

    public function getEsiClient(): EsiClientInterface
    {
        return $this->esiClient;
    }

    public function getAccount(): AccountInterface
    {
        return $this->account;
    }

    public function getServiceAccountProvider(): ServiceAccountProviderInterface
    {
        return $this->serviceAccountProvider;
    }

    public function getData(): DataInterface
    {
        return $this->data;
    }
}
