<?php

declare(strict_types=1);

namespace Neucore\Controller\App;

use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\StatelessHttpTransport;
use Neucore\Mcp\McpServer;
use Neucore\Service\AppAuth;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[OA\Tag(name: 'Application - MCP')]
class McpController
{
    public function __construct(
        private readonly McpServer $mcpServerFactory,
        private readonly AppAuth $appAuth,
    ) {}

    #[OA\Post(
        path: '/app/v1/mcp',
        operationId: 'mcpV1',
        description: 'Needs role: app-mcp.<br>Some tools need an additional role: app-mcp-chars, '
            . 'app-mcp-groups, app-mcp-services, app-mcp-tracking or app-mcp-esi-proxy. '
            . 'See doc/MCP-Server.md for the mapping.',
        summary: 'The Neucore MCP server.',
        security: [['BearerAuth' => []]],
        requestBody: new OA\RequestBody(
            description: 'JSON encoded MCP request body.',
            content: new OA\MediaType(
                mediaType: 'application/json',
                schema: new OA\Schema(),
            ),
        ),
        tags: ['Application - MCP'],
        parameters: [
            new OA\Parameter(
                name: 'MCP-Protocol-Version',
                description: 'The MCP protocol version for this request (e.g., "2026-07-28").',
                in: 'header',
                required: true,
                schema: new OA\Schema(type: 'string'),
            ),
            new OA\Parameter(
                name: 'Mcp-Method',
                description: 'Must mirror the JSON-RPC method in the request body '
                    . '(e.g., "tools/list", "tools/call", "server/discover").',
                in: 'header',
                required: true,
                schema: new OA\Schema(type: 'string'),
            ),
            new OA\Parameter(
                name: 'Mcp-Name',
                description: 'Required for tools/call and prompts/get: mirrors the tool or prompt name from the body.',
                in: 'header',
                required: false,
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OA\Response(
                response: '200',
                description: 'MCP response.',
                content: new OA\JsonContent(type: 'string'),
            ),
            new OA\Response(
                response: '204',
                description: 'Accepted. No outgoing messages at this time.',
            ),
            new OA\Response(response: '400', description: 'Bad Request (e.g., unsupported protocol version).'),
            new OA\Response(response: '403', description: 'Not authorized.'),
            new OA\Response(
                response: '429',
                description: 'Too Many Requests.',
                content: new OA\JsonContent(type: 'string'),
            ),
            new OA\Response(
                response: '500',
                description: 'Server error.',
                content: new OA\JsonContent(type: 'string'),
            ),
        ],
    )]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $roles = [];
        $app = $this->appAuth->getCurrentApp();
        if ($app !== null) {
            foreach ($app->getRoles() as $role) {
                $roles[] = $role->getName();
            }
        }

        $transport = new StatelessHttpTransport(
            $this->mcpServerFactory->createServer($roles),
            // Only use the default CorsMiddleware, not the DnsRebindingProtectionMiddleware
            // because there is a Neucore\Middleware\Psr15\DnsRebindingProtection.
            // See also StatelessHttpTransport::defaultMiddleware()
            middleware: [new CorsMiddleware()],
        );

        return $transport->handle($request);
    }
}
