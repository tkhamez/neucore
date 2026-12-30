<?php

declare(strict_types=1);

namespace Neucore\Data;

use Neucore\Plugin\Data\CoreServiceAccount;
use OpenApi\Spec as OAS;

#[OAS\Schema(required: ['serviceId', 'serviceName', 'characterId', 'playerId', 'username', 'status', 'name'])]
class ServiceAccount implements \JsonSerializable
{
    #[OAS\Property(property: 'serviceId', schema: new OAS\Schema(type: 'integer'))]
    private int $serviceId;

    #[OAS\Property(property: 'serviceName', schema: new OAS\Schema(type: 'string'))]
    private string $serviceName;

    #[OAS\Property(property: 'playerId', schema: new OAS\Schema(type: 'integer'))]
    private int $playerId;

    #[OAS\Property(property: 'characterId', schema: new OAS\Schema(type: 'integer', format: 'int64'))]
    private int $characterId;

    #[OAS\Property(property: 'username', schema: new OAS\Schema(type: 'string', nullable: true))]
    private ?string $username;

    #[OAS\Property(property: 'status', schema: new OAS\Schema(
        type: 'string',
        nullable: true,
        enum: ['Pending', 'Active', 'Deactivated', 'Unknown'],
    ))]
    private ?string $status;

    #[OAS\Property(property: 'name', schema: new OAS\Schema(type: 'string', nullable: true))]
    private ?string $name;

    public function __construct(
        int $serviceId,
        string $serviceName,
        int $playerId,
        int $characterId,
        ?string $username,
        ?string $status,
        ?string $name,
    ) {
        $this->serviceId = $serviceId;
        $this->serviceName = $serviceName;
        $this->playerId = $playerId;
        $this->characterId = $characterId;
        $this->username = $username;
        $this->status = $status;
        $this->name = $name;
    }

    /**
     * @return array<string, int|string|null>
     */
    public function jsonSerialize(): array
    {
        return [
            'serviceId' => $this->serviceId,
            'serviceName' => $this->serviceName,
            'playerId' => $this->playerId,
            'characterId' => $this->characterId,
            'username' => $this->username,
            'status' => $this->status,
            'name' => $this->name,
        ];
    }

    public function toCoreServiceAccount(): CoreServiceAccount
    {
        return new CoreServiceAccount(
            $this->serviceId,
            $this->serviceName,
            $this->playerId,
            $this->characterId,
            $this->username,
            $this->status,
            $this->name,
        );
    }
}
