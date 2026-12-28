<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Neucore\Entity\EveLogin;
use Neucore\Exception\RuntimeException;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Core\EsiClientInterface;
use Neucore\Service\AppAuth;
use Neucore\Service\EsiClient;
use Neucore\Storage\Interface\EsiHeaderStorage;
use Psr\Http\Client\ClientExceptionInterface;

class EsiTools
{
    private const DEFAULT_EVE_LOGIN = EveLogin::NAME_DEFAULT;

    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
        private readonly EsiClient $esiClient,
        private readonly AppAuth $appAuth,
        private readonly EsiHeaderStorage $storage,
    ) {}

    /**
     * @param int $characterId The EVE character ID to use for authentication
     * @param string $path The ESI API endpoint path (e.g. '/characters/{character_id}/titles')
     * @param string $method The HTTP method (default: 'GET')
     * @param string|null $body Optional request body for POST/PUT requests
     * @param string|null $compatibilityDate ESI compatibility date in YYYY-MM-DD format,
     *        it may not be in the future (UTC-11) (uses current date if not provided)
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'esi_request',
        description: "Make an authenticated EVE API (ESI) request using the character's ESI token. "
            . 'Quick rule: Auth required? → `esi_request`. Public endpoint? → `https://esi.evetech.net` directly. '
            . 'Some static data now requires the SDE instead of ESI; see neucore://doc/sde. '
            . 'SDE base URL: https://sde.evetech.net/tranquility/latest (redirects to a versioned release). '
            . 'Endpoints with a "security" entry in the ESI OpenAPI spec require authentication, '
            . 'all other endpoints are public. '
            . 'To get the OpenAPI spec with the latest compatibility date: '
            . '1) GET https://esi.evetech.net/meta/compatibility-dates '
            . '2) Read .compatibility_dates[0] '
            . '3) Use this value as compatibility_date in: '
            . 'https://esi.evetech.net/meta/openapi.json?compatibility_date=<DATE>. '
            . 'For information about rate limits and pagination see neucore://doc/esi-rate-limits '
            . 'and neucore://doc/esi-pagination. '
            . 'For an asset build & parse guide see neucore://doc/esi-assets. '
            . 'Key ESI endpoints include: '
            . 'POST /universe/names; body: array[integer<int64>]; '
            . 'public; Resolve a set of IDs to names and categories. '
            . 'POST /universe/ids; body: array[string]; public; Resolve a set of names to IDs. '
            . 'POST /characters/affiliation; body: array[integer<int64>]; public; Bulk lookup of character '
            . 'IDs to corporation, alliance and faction.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, openWorldHint: true),
    )]
    public function esiRequest(
        int $characterId,
        string $path,
        string $method = 'GET',
        ?string $body = null,
        ?string $compatibilityDate = null,
    ): array {
        if ($compatibilityDate === null) {
            // ESI uses UTC-11
            $compatibilityDate = gmdate('Y-m-d', time() - 11 * 3600);
        }

        if ($characterId <= 0) {
            throw new ToolCallException('Character ID must be a positive integer');
        }

        $character = $this->repositoryFactory->getCharacterRepository()->find($characterId);
        if ($character === null) {
            throw new ToolCallException('Character not found');
        }

        if (!$this->appAuth->isPlayerAllowed($character->getPlayer()->getId())) {
            throw new ToolCallException('Forbidden');
        }

        $esiToken = $character->getEsiToken(self::DEFAULT_EVE_LOGIN);
        if ($esiToken === null || $esiToken->getValidToken() !== true) {
            throw new ToolCallException('Character has no valid ESI token for the default login');
        }

        $limit = EsiClient::getLimitWaitTime(
            $this->storage,
            $path,
            $method,
            $characterId,
            EsiClient::DEFAULT_ERROR_LIMIT_REMAIN,
            EsiClient::DEFAULT_RATE_LIMIT_REMAIN_PERCENT,
        );
        $message = match ($limit['reason'] ?? null) {
            EsiClient::REASON_ERROR_LIMIT => EsiClient::MESSAGE_ERROR_LIMIT_REACHED,
            EsiClient::REASON_RATE_LIMITED => EsiClient::MESSAGE_RATE_LIMITED,
            EsiClient::REASON_THROTTLED => EsiClient::MESSAGE_THROTTLED,
            EsiClient::REASON_RATE_LIMIT_GROUP => sprintf(
                EsiClient::MESSAGE_RATE_LIMIT_GROUP_REACHED,
                (string) EsiClient::getRateLimitGroup($path, $method),
            ),
            default => null,
        };
        if ($message !== null) {
            throw new ToolCallException(
                "$message Retry after " . max(1, $limit['retryAt'] - time() . " seconds."),
            );
        }

        try {
            $response = $this->esiClient->request(
                $path,
                $method,
                $body,
                $characterId,
                self::DEFAULT_EVE_LOGIN,
                false,
                $compatibilityDate,
            );
        } catch (RuntimeException $e) {
            $errorMessage = match ($e->getCode()) {
                568420 => EsiClientInterface::ERROR_CHARACTER_NOT_FOUND,
                568421 => EsiClientInterface::ERROR_INVALID_TOKEN,
                568422 => EsiClientInterface::ERROR_INVALID_ESI_PATH,
                default => EsiClientInterface::ERROR_UNKNOWN,
            };
            throw new ToolCallException($errorMessage);
        } catch (ClientExceptionInterface $e) {
            throw new ToolCallException('ESI request failed: ' . $e->getMessage());
        }

        $statusCode = $response->getStatusCode();
        $responseBody = $response->getBody()->getContents();

        if ($statusCode >= 400) {
            $errorMessage = "ESI error ($statusCode): $responseBody";
            $retryAfter = $response->getHeader(EsiClient::HEADER_RETRY_AFTER)[0] ?? '';
            if ($retryAfter !== '') {
                $errorMessage .= " Retry After $retryAfter seconds.";
            }
            throw new ToolCallException($errorMessage);
        }

        $decoded = json_decode($responseBody, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new ToolCallException('Failed to decode body.');
        }
        if (!is_array($decoded)) {
            $decoded = ['result' => $decoded];
        }

        // Add value from X-Pages header to the result.
        // Note: The new cursor based pagination already includes the
        // before and after tokens in the body.
        $content = $decoded;
        $page = $response->getHeader(EsiClient::HEADER_PAGES)[0] ?? '';
        if ($page !== '') {
            $content = array_merge($content, ['x-pages' => $page]);
        }

        return $content;
    }
}
