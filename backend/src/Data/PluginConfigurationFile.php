<?php

declare(strict_types=1);

namespace Neucore\Data;

use OpenApi\Spec as OAS;

/**
 * Plugin configuration from YAML file.
 *
 * API: The required properties are necessary for the service page where users register their account. The rest
 * is necessary for the admin page.
 */
#[OAS\Schema(required: ['properties', 'actions'])]
class PluginConfigurationFile extends PluginConfiguration implements \JsonSerializable
{
    public const TYPE_GENERAL = 'general';

    public const TYPE_SERVICE = 'service';

    public const PROPERTY_USERNAME = 'username';

    public const PROPERTY_PASSWORD = 'password';

    public const PROPERTY_EMAIL = 'email';

    public const PROPERTY_STATUS = 'status';

    public const PROPERTY_NAME = 'name';

    public const ACTION_UPDATE_ACCOUNT = 'update-account';

    public const ACTION_RESET_PASSWORD = 'reset-password';

    #[OAS\Property]
    public string $name = '';

    /**
     * Not part of the file but will be set when the plugin implementation is loaded.
     *
     * @var string[]
     */
    #[OAS\Property(
        schema: new OAS\Schema(
            type: 'array',
            items: new OAS\Schema\Items(type: 'string', enum: ['general', 'service']),
        ),
    )]
    public array $types = [];

    public string $phpClass = '';

    public string $psr4Prefix = '';

    public string $psr4Path = '';

    #[OAS\Property]
    public bool $oneAccount = false;

    /**
     * @var string[]
     */
    #[OAS\Property(
        schema: new OAS\Schema(
            type: 'array',
            items: new OAS\Schema\Items(type: 'string', enum: ['username', 'password', 'email', 'status', 'name']),
        ),
    )]
    public array $properties = [];

    #[OAS\Property]
    public bool $showPassword = false;

    /**
     * @var string[]
     */
    #[OAS\Property(
        schema: new OAS\Schema(
            type: 'array',
            items: new OAS\Schema\Items(type: 'string', enum: ['update-account', 'reset-password']),
        ),
    )]
    public array $actions = [];

    /**
     * @var string[]
     */
    public array $redirectRequestNames = [];

    /**
     * @param array<string, mixed> $data Array created from jsonSerialize(), except "types".
     */
    public static function fromArray(array $data): self
    {
        $obj = new self();

        $obj->name = $data['name'] ?? '';
        $obj->phpClass = $data['phpClass'] ?? '';
        $obj->psr4Prefix = $data['psr4Prefix'] ?? '';
        $obj->psr4Path = $data['psr4Path'] ?? '';
        $obj->oneAccount = $data['oneAccount'] ?? false;
        $obj->properties = $data['properties'] ?? [];
        $obj->showPassword = $data['showPassword'] ?? false;
        $obj->actions = $data['actions'] ?? [];
        $obj->redirectRequestNames = $data['redirectRequestNames'] ?? [];

        self::fromArrayCommon($obj, $data);

        return $obj;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(bool $fullConfig = true, bool $includeBackendOnly = true): array
    {
        $result = [
            'name' => $this->name,
            'types' => $this->types,
            'phpClass' => $this->phpClass,
            'psr4Prefix' => $this->psr4Prefix,
            'psr4Path' => $this->psr4Path,
            'oneAccount' => $this->oneAccount,
            'properties' => $this->properties,
            'showPassword' => $this->showPassword,
            'actions' => $this->actions,
            # "redirectRequestNames" is not needed here
        ];

        return $this->jsonSerializeCommon($result, $fullConfig, $includeBackendOnly);
    }
}
