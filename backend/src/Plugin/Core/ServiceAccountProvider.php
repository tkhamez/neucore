<?php

declare(strict_types=1);

namespace Neucore\Plugin\Core;

use Neucore\Data\ServiceAccount;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Data\CoreServiceAccount;
use Neucore\Service\PluginLoader;

/**
 * Returns service accounts of all active plugins for a player.
 *
 * Made available to plugins via the Factory. It uses the PluginLoader (and not PluginService)
 * because the latter depends on the Factory and could therefore not be created by it.
 */
class ServiceAccountProvider implements ServiceAccountProviderInterface
{
    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
        private readonly PluginLoader $pluginLoader,
    ) {}

    /**
     * @return CoreServiceAccount[]|null
     */
    public function getServiceAccounts(int $playerId): ?array
    {
        $player = $this->repositoryFactory->getPlayerRepository()->find($playerId);
        if ($player === null) {
            return null;
        }

        $accounts = $this->pluginLoader->getActiveServiceAccounts($player, true);

        return array_map(fn(ServiceAccount $account) => $account->toCoreServiceAccount(), $accounts);
    }
}
