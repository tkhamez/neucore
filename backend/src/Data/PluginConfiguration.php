<?php

declare(strict_types=1);

namespace Neucore\Data;

use OpenApi\Spec as OAS;

/**
 * Common properties from plugin.yml (defaults) and database (current values).
 */
abstract class PluginConfiguration
{
    /**
     * Directory where the plugin.yml file is stored.
     *
     * Only from database but always set when the data from the file is read.
     */
    #[OAS\Property]
    public string $directoryName = '';

    /**
     * @var PluginConfigurationURL[]
     */
    #[OAS\Property(schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/PluginConfigurationURL')))]
    public array $URLs = [];

    #[OAS\Property]
    public string $textTop = '';

    #[OAS\Property]
    public string $textAccount = '';

    #[OAS\Property]
    public string $textRegister = '';

    #[OAS\Property]
    public string $textPending = '';

    #[OAS\Property]
    public string $configurationData = '';

    public static function isValidDirectoryName(string $directoryName): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9+-._]+$/', $directoryName);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected static function fromArrayCommon(self $obj, array $data): void
    {
        $directoryName = $data['directoryName'] ?? '';
        if (!is_string($directoryName) || !self::isValidDirectoryName($directoryName)) {
            $directoryName = '';
        }
        $obj->directoryName = $directoryName;

        $obj->URLs = [];
        foreach ($data['URLs'] ?? [] as $urlData) {
            $urlObj = new PluginConfigurationURL();
            $urlObj->url = $urlData['url'] ?? '';
            $urlObj->title = $urlData['title'] ?? '';
            $urlObj->target = $urlData['target'] ?? '';
            $obj->URLs[] = $urlObj;
        }

        $obj->textTop = $data['textTop'] ?? '';
        $obj->textAccount = $data['textAccount'] ?? '';
        $obj->textRegister = $data['textRegister'] ?? '';
        $obj->textPending = $data['textPending'] ?? '';
        $obj->configurationData = $data['configurationData'] ?? '';
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    protected function jsonSerializeCommon(array $result, bool $fullConfig, bool $includeBackendOnly): array
    {
        $result['directoryName'] = $this->directoryName;

        $result['URLs'] = array_map(function (PluginConfigurationURL $item) {
            return $item->jsonSerialize();
        }, ($this->URLs));

        $result['textTop'] = $this->textTop;
        $result['textAccount'] = $this->textAccount;
        $result['textRegister'] = $this->textRegister;
        $result['textPending'] = $this->textPending;
        $result['configurationData'] = $this->configurationData;

        if (!$includeBackendOnly) {
            unset($result['phpClass']);
            unset($result['psr4Prefix']);
            unset($result['psr4Path']);
        }

        if (!$fullConfig) {
            // keep only required API properties
            unset($result['phpClass']);
            unset($result['psr4Prefix']);
            unset($result['psr4Path']);
            unset($result['directoryName']);
        }

        return $result;
    }
}
