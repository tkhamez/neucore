<?php

declare(strict_types=1);

namespace Neucore\Mcp;

use Mcp\Schema\ServerCapabilities;
use Mcp\Server\Builder;
use Mcp\Server\Capability\Attribute\McpResource;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Server;
use Mcp\Server\Stateless\StatelessProtocol;
use Neucore\Entity\Role;
use Neucore\Entity\SystemVariable;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Resources\DocResources;
use Neucore\Mcp\Tools\AffiliationTools;
use Neucore\Mcp\Tools\CharacterTools;
use Neucore\Mcp\Tools\DocTools;
use Neucore\Mcp\Tools\EsiTools;
use Neucore\Mcp\Tools\GroupTools;
use Neucore\Mcp\Tools\RateLimitTools;
use Neucore\Mcp\Tools\ServiceTools;
use Neucore\Mcp\Tools\TrackingTools;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

class McpServer
{
    /**
     * All classes that provide MCP tools or resources, listed explicitly instead of
     * relying on filesystem discovery: deterministic, and no symfony/finder dependency.
     *
     * @var list<class-string>
     */
    private const ELEMENT_CLASSES = [
        // Tools
        AffiliationTools::class,
        CharacterTools::class,
        DocTools::class,
        EsiTools::class,
        GroupTools::class,
        RateLimitTools::class,
        ServiceTools::class,
        TrackingTools::class,
        // Resources
        DocResources::class,
    ];

    /**
     * Maps tool classes to the app role that is required in addition to app-mcp. All tools of
     * such a class need the role. Classes without an entry and resources only require app-mcp.
     *
     * @var array<class-string, non-empty-string>
     */
    private const CLASS_ROLES = [
        CharacterTools::class => Role::APP_MCP_CHARS,
        EsiTools::class => Role::APP_MCP_ESI_PROXY,
        GroupTools::class => Role::APP_MCP_GROUPS,
        ServiceTools::class => Role::APP_MCP_SERVICES,
        TrackingTools::class => Role::APP_MCP_TRACKING,
    ];

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly RepositoryFactory $repositoryFactory,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * $roles contains the role names that are assigned to the app that makes the current request.
     * Tool classes that require an additional role (see CLASS_ROLES) are only registered if the
     * app has that role. This applies to both tools/list and tools/call: calling a tool that was
     * not registered returns a "tool not found" error.
     *
     * @param string[] $roles
     */
    public function createServer(array $roles): StatelessProtocol
    {
        $builder = Server::builder()
            ->setServerInfo(
                $this->getName(),
                NEUCORE_VERSION,
                'MCP server for ' . NEUCORE_NAME . ' EVE Online data',
            )
            ->setContainer($this->container)
            ->setInstructions(
                'This server provides additional guidance on using its tools as resources (neucore://doc/*). '
                . 'For clients that do not support MCP resources, the same documentation is available via the '
                . 'get_documentation tool.',
            )
            ->setCapabilities(
                (new ServerCapabilities(
                    tools: true,
                    resources: true,
                    prompts: false,
                    logging: false,
                    completions: false,
                )),
            )
            ->setLogger($this->getLogger());

        foreach (self::ELEMENT_CLASSES as $class) {
            $requiredRole = self::CLASS_ROLES[$class] ?? null;
            if ($requiredRole !== null && !in_array($requiredRole, $roles, true)) {
                continue;
            }
            $this->registerClass($builder, $class);
        }

        return $builder->buildStateless();
    }

    /**
     * @param class-string $class
     */
    private function registerClass(Builder $builder, string $class): void
    {
        try {
            $reflectionClass = new \ReflectionClass($class);
        } catch (/* @phpstan-ignore catch.neverThrown */ \ReflectionException $e) {
            $this->logger->critical($e->getMessage());
            return;
        }
        foreach ($reflectionClass->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $this->registerElement($builder, $class, $method);
        }
    }

    /**
     * Registers a tool or resource element.
     *
     * The builder's manual registration does not read the McpTool or McpResource
     * attributes for the element metadata (it only derives the input schema from
     * them), so the metadata is passed explicitly here. The attributes remain
     * the single source of truth for all element metadata.
     *
     * @param class-string $class
     */
    private function registerElement(Builder $builder, string $class, \ReflectionMethod $method): void
    {
        $toolAttributes = $method->getAttributes(McpTool::class);
        if ([] !== $toolAttributes) {
            $tool = $toolAttributes[0]->newInstance();
            if ($tool instanceof McpTool) {
                $builder->addTool(
                    [$class, $method->getName()],
                    name: $tool->name,
                    title: $tool->title,
                    description: $tool->description,
                    annotations: $tool->annotations,
                    outputSchema: $tool->outputSchema,
                );
            }

            return;
        }

        $resourceAttributes = $method->getAttributes(McpResource::class);
        if ([] !== $resourceAttributes) {
            $resource = $resourceAttributes[0]->newInstance();
            if ($resource instanceof McpResource) {
                $builder->addResource(
                    [$class, $method->getName()],
                    $resource->uri,
                    name: $resource->name,
                    title: $resource->title,
                    description: $resource->description,
                    mimeType: $resource->mimeType,
                    annotations: $resource->annotations,
                );
            }
        }
    }

    private function getName(): string
    {
        $variable = $this->repositoryFactory
            ->getSystemVariableRepository()
            ->find(SystemVariable::CUSTOMIZATION_DOCUMENT_TITLE);

        if ($variable !== null && $variable->getValue() !== '') {
            return NEUCORE_NAME . ' - ' . $variable->getValue();
        }

        return NEUCORE_NAME;
    }

    private function getLogger(): LoggerInterface
    {
        return // The standard logger logs everything, but there are many debug messages from
            // the library; however, we only want to include warnings and above in our log.
            new class ($this->logger) implements LoggerInterface {
                private readonly LoggerInterface $inner;

                public function __construct(LoggerInterface $inner)
                {
                    $this->inner = $inner;
                }

                /** @noinspection PhpMultipleClassDeclarationsInspection */
                public function emergency(\Stringable|string $message, array $context = []): void
                {
                    $this->inner->emergency($message, $context);
                }

                /** @noinspection PhpMultipleClassDeclarationsInspection */
                public function alert(\Stringable|string $message, array $context = []): void
                {
                    $this->inner->alert($message, $context);
                }

                /** @noinspection PhpMultipleClassDeclarationsInspection */
                public function critical(\Stringable|string $message, array $context = []): void
                {
                    $this->inner->critical($message, $context);
                }

                /** @noinspection PhpMultipleClassDeclarationsInspection */
                public function error(\Stringable|string $message, array $context = []): void
                {
                    $this->inner->error($message, $context);
                }

                /** @noinspection PhpMultipleClassDeclarationsInspection */
                public function warning(\Stringable|string $message, array $context = []): void
                {
                    $this->inner->warning($message, $context);
                }

                /** @noinspection PhpMultipleClassDeclarationsInspection */
                public function notice(\Stringable|string $message, array $context = []): void {}

                /** @noinspection PhpMultipleClassDeclarationsInspection */
                public function info(\Stringable|string $message, array $context = []): void {}

                /** @noinspection PhpMultipleClassDeclarationsInspection */
                public function debug(\Stringable|string $message, array $context = []): void {}

                /** @noinspection PhpMultipleClassDeclarationsInspection */
                public function log($level, \Stringable|string $message, array $context = []): void
                {
                    $levels = [
                        LogLevel::WARNING,
                        LogLevel::ERROR,
                        LogLevel::CRITICAL,
                        LogLevel::ALERT,
                        LogLevel::EMERGENCY,
                    ];
                    if (in_array($level, $levels, true)) {
                        $this->inner->log($level, $message, $context);
                    }
                }
            };
    }
}
