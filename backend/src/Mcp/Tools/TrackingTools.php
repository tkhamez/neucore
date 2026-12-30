<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Server\Exception\ToolCallException;
use Neucore\Entity\CorporationMember;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\AppAuth;

class TrackingTools
{
    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
        private readonly AppAuth $appAuth,
    ) {}

    /**
     * @param int $corporationId The corporation ID
     * @param array<string, mixed> $filter
     * @return array<string, mixed>[]
     */
    #[McpTool(
        name: 'get_member_tracking',
        description: 'Get member tracking data for a corporation, if it is available on Neucore.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => ['string', 'null']],
                    'location' => [
                        'type' => ['object', 'null'],
                        'properties' => [
                            'id' => ['type' => ['integer', 'null']],
                            'category' => ['type' => ['string', 'null']],
                            'name' => ['type' => ['string', 'null']],
                        ],
                    ],
                    'logoffDate' => ['type' => ['string', 'null']],
                    'logonDate' => ['type' => ['string', 'null']],
                    'shipType' => [
                        'type' => ['object', 'null'],
                        'properties' => [
                            'id' => ['type' => ['integer', 'null']],
                            'name' => ['type' => ['string', 'null']],
                        ],
                    ],
                    'startDate' => ['type' => ['string', 'null']],
                    'missingCharacterMailSentDate' => ['type' => ['string', 'null']],
                    'missingCharacterMailSentResult' => ['type' => ['string', 'null']],
                    'missingCharacterMailSentNumber' => ['type' => ['integer', 'null']],
                    'character' => [
                        'type' => ['object', 'null'],
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'main' => ['type' => 'boolean'],
                            'created' => ['type' => ['string', 'null']],
                            'lastUpdate' => ['type' => ['string', 'null']],
                            'validToken' => ['type' => ['boolean', 'null']],
                            'validTokenTime' => ['type' => ['string', 'null']],
                            'tokenLastChecked' => ['type' => ['string', 'null']],
                        ],
                        'required' => ['id', 'name'],
                    ],
                    'player' => [
                        'type' => ['object', 'null'],
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                        ],
                        'required' => ['id', 'name'],
                    ],
                ],
                'required' => ['id', 'name'],
            ],
        ],
    )]
    public function getMemberTracking(
        int $corporationId,
        #[Schema(
            definition: [
                'type' => 'object',
                'description' => 'Filter criteria for corporation member tracking',
                'properties' => [
                    'active' => ['type' => 'integer', 'description' => 'Maximum age of active members in days'],
                    'inactive' => ['type' => 'integer', 'description' => 'Maximum age of inactive members in days'],
                    'account' => ['type' => 'boolean', 'description' => 'Filter by "belongs to a player account"'],
                    'tokenStatus' => [
                        'type' => 'integer',
                        'enum' => [1, 2, 3],
                        'description' => '1=valid, 2=invalid, 3=none',
                    ],
                    'tokenChanged' => ['type' => 'integer', 'description' => 'Maximum days since token status changed'],
                    'mailCount' => ['type' => 'integer', 'description' => 'Minimum number of missing character mails'],
                ],
            ],
        )]
        array $filter = [],
    ): array {
        $corporation = $this->repositoryFactory->getCorporationRepository()->find($corporationId);
        if ($corporation === null) {
            throw new ToolCallException('Corporation not found');
        }

        if (!$this->appAuth->isCorporationAllowed($corporationId)) {
            throw new ToolCallException('Forbidden');
        }

        $repository = $this->repositoryFactory->getCorporationMemberRepository();
        $repository->resetCriteria();

        if (!empty($filter['active'])) {
            $repository->setActive((int) $filter['active']);
        }

        if (!empty($filter['inactive'])) {
            $repository->setInactive((int) $filter['inactive']);
        }

        if (array_key_exists('account', $filter) && $filter['account'] !== null) {
            $repository->setAccount((bool) $filter['account']);
        }

        if (!empty($filter['tokenStatus'])) {
            $repository->setTokenStatus((int) $filter['tokenStatus']);
        }

        if (!empty($filter['tokenChanged'])) {
            $repository->setTokenChanged((int) $filter['tokenChanged']);
        }

        if (!empty($filter['mailCount'])) {
            $repository->setMailCount((int) $filter['mailCount']);
        }

        $members = $repository->findMatching($corporationId);

        return array_map(fn(CorporationMember $member) => $member->jsonSerialize(), $members);
    }
}
