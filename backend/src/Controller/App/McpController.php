<?php

declare(strict_types=1);

namespace Neucore\Controller\App;

use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\StatelessHttpTransport;
use Neucore\Mcp\McpServer;
use Neucore\Service\AppAuth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Application - MCP')]
class McpController
{
    public function __construct(
        private readonly McpServer $mcpServerFactory,
        private readonly AppAuth $appAuth,
    ) {}

    #[OAS\Operation\Post(
        path: '/app/v1/mcp',
        operationId: 'mcpV1',
        description: 'Needs role: app-mcp.<br>Some tools need an additional role: app-mcp-chars, '
            . 'app-mcp-groups, app-mcp-services, app-mcp-tracking or app-mcp-esi-proxy. '
            . 'See doc/MCP-Server.md for the mapping.',
        summary: 'The Neucore MCP server.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        requestBody: new OAS\RequestBody(
            description: 'JSON encoded MCP request body.',
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(),
            ),
        ),
        tags: ['Application - MCP'],
        parameters: [
            new OAS\Parameter(
                name: 'MCP-Protocol-Version',
                description: 'The MCP protocol version for this request (e.g., "2026-07-28").',
                in: 'header',
                required: true,
                schema: new OAS\Schema(type: 'string'),
            ),
            new OAS\Parameter(
                name: 'Mcp-Method',
                description: 'Must mirror the JSON-RPC method in the request body '
                    . '(e.g., "tools/list", "tools/call", "server/discover").',
                in: 'header',
                required: true,
                schema: new OAS\Schema(type: 'string'),
            ),
            new OAS\Parameter(
                name: 'Mcp-Name',
                description: 'Required for tools/call and prompts/get: mirrors the tool or prompt name from the body.',
                in: 'header',
                required: false,
                schema: new OAS\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'MCP response.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(
                response: '204',
                description: 'Accepted. No outgoing messages at this time.',
            ),
            new OAS\Response(response: '400', description: 'Bad Request (e.g., unsupported protocol version).'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(
                response: '429',
                description: 'Too Many Requests.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(
                response: '500',
                description: 'Server error.',
                content: new OAS\MediaType\Json(type: 'string'),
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
