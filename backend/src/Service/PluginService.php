<?php

declare(strict_types=1);

namespace Neucore\Service;

use Neucore\Data\PluginConfigurationFile;
use Neucore\Entity\Character;
use Neucore\Entity\Player;
use Neucore\Entity\Plugin;
use Neucore\Exception\RuntimeException;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Exception;
use Neucore\Plugin\ServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * High-level operations on plugins.
 *
 * Reading plugin configuration files and loading plugin implementations is done by the
 * PluginLoader, so that the plugin Factory does not depend on this class (the Factory is
 * needed by the PluginLoader to create plugin implementations).
 */
class PluginService
{
    /**
     * @var array<int, Plugin>
     */
    private array $plugins = [];

    public function __construct(
        private readonly LoggerInterface $log,
        private readonly RepositoryFactory $repositoryFactory,
        private readonly AccountGroup $accountGroup,
        private readonly PluginLoader $pluginLoader,
    ) {}

    public function getPlugin(int $id, bool $ignoreFileError = false): ?Plugin
    {
        if (isset($this->plugins[$id])) {
            return $this->plugins[$id];
        }

        $plugin = $this->repositoryFactory->getPluginRepository()->find($id);
        if (!$plugin) {
            return null;
        }

        try {
            $this->pluginLoader->addConfigurationFromFile($plugin);
        } catch (RuntimeException) {
            if (!$ignoreFileError) {
                return null;
            }
        }

        if (!$ignoreFileError) {
            $this->plugins[$id] = $plugin;
        }

        return $plugin;
    }

    /**
     * @return array<string, int|string>[]
     */
    public function updatePlayerAccounts(Player $player, ?Player $from = null): array
    {
        $updated = [];

        $plugins = $this->pluginLoader->getActivePlugins();
        foreach ($plugins as $plugin) {
            try {
                $this->pluginLoader->addConfigurationFromFile($plugin);
            } catch (RuntimeException) {
                continue;
            }

            // Check if the service has the "update-account" action
            $actions = $plugin->getConfigurationFile() ? $plugin->getConfigurationFile()->actions : [];
            if (!in_array(PluginConfigurationFile::ACTION_UPDATE_ACCOUNT, $actions)) {
                continue;
            }

            $implementation = $this->pluginLoader->getPluginImplementation($plugin);
            if (!$implementation instanceof ServiceInterface) {
                continue;
            }

            if ($from) {
                try {
                    $implementation->moveServiceAccount($player->getId(), $from->getId());
                } catch (Exception) {
                    // Ignore, plugin should log errors.
                }
            }

            $accounts = [];
            try {
                $accounts = $this->pluginLoader->getAccounts($implementation, $player->getCharacters());
            } catch (Exception) {
                // Do nothing, service should log its errors
            }

            foreach ($accounts as $account) {
                $character = $player->getCharacter($account->getCharacterId());
                $error = $this->updateServiceAccount($character, $implementation);
                if ($error === null) {
                    $updated[] = [
                        'serviceName' => $plugin->getName(),
                        'characterId' => $account->getCharacterId(),
                    ];
                } else {
                    $serviceName = $plugin->getName();
                    $this->log->error("PluginService::updatePlayerAccounts: $serviceName: $error");
                }
            }
        }

        return $updated;
    }

    /**
     * @return string|null Error message (can be empty) or null on success.
     */
    public function updateServiceAccount(?Character $character, ServiceInterface $serviceImplementation): ?string
    {
        if (!$character) {
            // Does not happen but makes it easier in other places.
            return 'No character provided.';
        }

        $main = null;
        if ($character->getPlayer()->getMain() !== null) {
            $main = $character->getPlayer()->getMain()->toCoreCharacter();
        }

        try {
            $serviceImplementation->updateAccount(
                $character->toCoreCharacter(),
                $this->accountGroup->getCoreGroups($character->getPlayer()),
                $main,
            );
        } catch (Exception $e) {
            return $e->getMessage();
        }

        return null;
    }
}
