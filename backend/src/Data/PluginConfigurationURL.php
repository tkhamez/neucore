<?php

declare(strict_types=1);

namespace Neucore\Data;

use OpenApi\Spec as OAS;

#[OAS\Schema(required: ['url', 'title', 'target'])]
class PluginConfigurationURL implements \JsonSerializable
{
    #[OAS\Property(schema: new OAS\Schema(description: 'placeholders: {plugin_id}, {username}, {password}, {email}'))]
    public string $url = '';

    #[OAS\Property]
    public string $title = '';

    #[OAS\Property]
    public string $target = '';

    /**
     * @return array<string, string>
     */
    public function jsonSerialize(): array
    {
        return [
            'url' => $this->url,
            'title' => $this->title,
            'target' => $this->target,
        ];
    }
}
