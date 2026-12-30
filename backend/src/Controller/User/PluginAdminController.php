<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Data\PluginConfiguration;
use Neucore\Data\PluginConfigurationFile;
use Neucore\Entity\Plugin;
use Neucore\Data\PluginConfigurationDatabase;
use Neucore\Factory\RepositoryFactory;
use Neucore\Log\Context;
use Neucore\Plugin\Exception;
use Neucore\Service\Config;
use Neucore\Service\ObjectManager;
use Neucore\Service\PluginLoader;
use Neucore\Service\PluginService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'PluginAdmin', description: 'Plugin administration.')]
class PluginAdminController extends BaseController
{
    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        private readonly PluginService $pluginService,
        private readonly PluginLoader $pluginLoader,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);
    }

    #[OAS\Operation\Get(
        path: '/user/plugin-admin/{id}/get',
        operationId: 'pluginAdminGet',
        description: 'Needs role: plugin-admin',
        summary: 'Returns plugin.',
        security: [new OAS\Security\Requirement(scheme: 'Session')],
        tags: ['PluginAdmin'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                description: 'ID of the plugin.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The service.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Plugin'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Plugin not found.'),
        ],
    )]
    public function get(string $id): ResponseInterface
    {
        // Get service with data from plugin.yml
        $plugin = $this->pluginService->getPlugin((int) $id, true);

        if (!$plugin) {
            return $this->response->withStatus(404);
        }

        // Load implementation to fill the "types" property of the "configurationFile" property of the plugin.
        $this->pluginLoader->getPluginImplementation($plugin);

        return $this->withJson($plugin->jsonSerialize(false, true, false));
    }

    #[OAS\Operation\Get(
        path: '/user/plugin-admin/list',
        operationId: 'pluginAdminList',
        description: 'Needs role: plugin-admin',
        summary: 'Lists all plugins.',
        security: [new OAS\Security\Requirement(scheme: 'Session')],
        tags: ['PluginAdmin'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of plugins.',
                content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Plugin')),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
    )]
    public function list(): ResponseInterface
    {
        return $this->withJson($this->repositoryFactory->getPluginRepository()->findBy([], ['name' => 'ASC']));
    }

    #[OAS\Operation\Get(
        path: '/user/plugin-admin/configurations',
        operationId: 'pluginAdminConfigurations',
        description: 'Needs role: plugin-admin',
        summary: 'Returns data from plugin.yml files and their directory.',
        security: [new OAS\Security\Requirement(scheme: 'Session')],
        tags: ['PluginAdmin'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of files.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/PluginConfigurationFile'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: 'When a YAML file could not be parsed.'),
        ],
    )]
    public function configurations(Config $config, PluginLoader $pluginLoader): ResponseInterface
    {
        $basePath = is_string($config['plugins_install_dir']) ? $config['plugins_install_dir'] : '';

        if (empty($basePath) || !is_dir($basePath)) {
            return $this->withJson([]);
        }

        $configurations = [];
        foreach (new \DirectoryIterator($basePath) as $fileInfo) {
            /* @var $fileInfo \DirectoryIterator */

            if (!$fileInfo->isDir() || $fileInfo->isDot()) {
                continue;
            }

            $directoryName = $fileInfo->getFilename();

            if (!file_exists("$basePath/$directoryName/plugin.yml")) {
                continue;
            }

            $pluginConfig = $pluginLoader->getConfigurationFromConfigFile($directoryName);
            if (!$pluginConfig) {
                return $this->response->withStatus(500);
            }

            // Load implementation to fill the "types" property of the "configurationFile" property of the plugin.
            $pluginLoader->loadPluginImplementation($pluginConfig);

            $configurations[] = $pluginConfig;
        }

        uasort($configurations, function (PluginConfigurationFile $a, PluginConfigurationFile $b) {
            $compareA = implode(',', $a->types) . "$a->name|$a->directoryName";
            $compareB = implode(',', $b->types) . "$b->name|$a->directoryName";
            if ($compareA < $compareB) {
                return -1;
            } elseif ($compareA > $compareB) {
                return 1;
            }
            return 0;
        });

        return $this->withJson(array_map(function (PluginConfigurationFile $configuration) {
            return $configuration->jsonSerialize(true, false);
        }, array_values($configurations)));
    }

    #[OAS\Operation\Post(
        path: '/user/plugin-admin/create',
        operationId: 'pluginAdminCreate',
        description: 'Needs role: plugin-admin',
        summary: 'Creates a plugin.',
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
        requestBody: new OAS\RequestBody(
            content: new OAS\MediaType(
                mediaType: 'application/x-www-form-urlencoded',
                schema: new OAS\Schema(
                    required: ['name'],
                    properties: [
                        new OAS\Property(
                            property: 'name',
                            schema: new OAS\Schema(description: 'Name of the plugin.', type: 'string', maxLength: 255),
                        ),
                    ],
                    type: 'object',
                ),
            ),
        ),
        tags: ['PluginAdmin'],
        responses: [
            new OAS\Response(
                response: '201',
                description: 'The new plugin.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Plugin'),
            ),
            new OAS\Response(response: '400', description: 'Name is missing.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $name = $this->getBodyParam($request, 'name', '');
        if (empty($name)) {
            return $this->response->withStatus(400);
        }

        $plugin = (new Plugin())->setName($name);
        $this->objectManager->persist($plugin);

        return $this->flushAndReturn(201, $plugin);
    }

    #[OAS\Operation\Put(
        path: '/user/plugin-admin/{id}/rename',
        operationId: 'pluginAdminRename',
        description: 'Needs role: plugin-admin',
        summary: 'Renames a plugin.',
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
        requestBody: new OAS\RequestBody(
            content: new OAS\MediaType(
                mediaType: 'application/x-www-form-urlencoded',
                schema: new OAS\Schema(
                    required: ['name'],
                    properties: [
                        new OAS\Property(
                            property: 'name',
                            schema: new OAS\Schema(description: 'New name for the plugin.', type: 'string', maxLength: 255),
                        ),
                    ],
                    type: 'object',
                ),
            ),
        ),
        tags: ['PluginAdmin'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                description: 'ID of the plugin.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Plugin was renamed.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Plugin'),
            ),
            new OAS\Response(response: '400', description: 'Name is missing.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Plugin not found.'),
        ],
    )]
    public function rename(string $id, ServerRequestInterface $request): ResponseInterface
    {
        $plugin = $this->repositoryFactory->getPluginRepository()->find((int) $id);
        if ($plugin === null) {
            return $this->response->withStatus(404);
        }

        $name = $this->getBodyParam($request, 'name', '');
        if (empty($name)) {
            return $this->response->withStatus(400);
        }

        $plugin->setName($name);

        return $this->flushAndReturn(200, $plugin);
    }

    #[OAS\Operation\Delete(
        path: '/user/plugin-admin/{id}/delete',
        operationId: 'pluginAdminDelete',
        description: 'Needs role: plugin-admin',
        summary: 'Deletes a plugin.',
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
        tags: ['PluginAdmin'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                description: 'ID of the plugin.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Plugin was deleted.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Plugin not found.'),
        ],
    )]
    public function delete(string $id): ResponseInterface
    {
        $plugin = $this->repositoryFactory->getPluginRepository()->find((int) $id);
        if ($plugin === null) {
            return $this->response->withStatus(404);
        }

        $this->objectManager->remove($plugin);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/plugin-admin/{id}/save-configuration',
        operationId: 'pluginAdminSaveConfiguration',
        description: 'Needs role: plugin-admin',
        summary: 'Saves the plugin configuration.',
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
        requestBody: new OAS\RequestBody(
            description: 'JSON encoded data.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(ref: '#/components/schemas/PluginConfigurationDatabase'),
            ),
        ),
        tags: ['PluginAdmin'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                description: 'ID of the plugin.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Configuration changed.'),
            new OAS\Response(response: '400', description: 'Invalid input.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Variable not found.'),
        ],
    )]
    public function saveConfiguration(
        string                 $id,
        ServerRequestInterface $request,
        PluginLoader           $pluginLoader,
        LoggerInterface        $logger,
    ): ResponseInterface {
        $plugin = $this->repositoryFactory->getPluginRepository()->find((int) $id);
        if ($plugin === null) {
            return $this->response->withStatus(404);
        }

        $data = \json_decode((string) $request->getBody(), true);
        if (!is_array($data) || array_is_list($data)) {
            return $this->response->withStatus(400);
        }
        if (
            isset($data['directoryName'])
            && (
                !is_string($data['directoryName'])
                || !PluginConfiguration::isValidDirectoryName($data['directoryName'])
            )
        ) {
            return $this->response->withStatus(400);
        }

        $configRequest = PluginConfigurationDatabase::fromArray($data);
        $plugin->setConfigurationDatabase($configRequest);

        $response = $this->flushAndReturn(204);

        if ($response->getStatusCode() !== 500) {
            $implementation = $pluginLoader->getPluginImplementation($plugin);
            try {
                $implementation?->onConfigurationChange();
            } catch (Exception $e) {
                $logger->error($e->getMessage(), [Context::EXCEPTION => $e]);
            }
        }

        return $response;
    }
}
