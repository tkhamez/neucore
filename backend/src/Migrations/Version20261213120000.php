<?php

/** @noinspection PhpUnused */

declare(strict_types=1);

namespace Neucore\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Neucore\Entity\Role;

/**
 * Adds the new MCP app roles and assigns them to all apps that have the app-mcp role, so that
 * existing integrations keep working unchanged.
 */
final class Version20261213120000 extends AbstractMigration
{
    /**
     * New MCP roles: role ID => role name.
     */
    private const NEW_ROLES = [
        27 => Role::APP_MCP_CHARS,
        28 => Role::APP_MCP_GROUPS,
        29 => Role::APP_MCP_SERVICES,
        30 => Role::APP_MCP_TRACKING,
        31 => Role::APP_MCP_ESI_PROXY,
    ];

    public function getDescription(): string
    {
        return 'Adds the MCP roles and assigns them to all apps that have the app-mcp role.';
    }

    public function up(Schema $schema): void
    {
        foreach (self::NEW_ROLES as $roleId => $roleName) {
            $this->connection->executeQuery(
                'INSERT INTO roles (id, name) VALUES (?, ?)',
                [$roleId, $roleName],
            );
        }

        // Assign all new roles to existing apps that have the app-mcp role (ID 26)
        // so that existing integrations keep working unchanged.
        $apps = $this->connection
            ->executeQuery('SELECT app_id FROM app_role WHERE role_id = 26') // app-mcp
            ->fetchAllAssociative();

        foreach ($apps as $app) {
            foreach (array_keys(self::NEW_ROLES) as $roleId) {
                $this->connection->executeQuery(
                    'INSERT INTO app_role (app_id, role_id) VALUES (?, ?)',
                    [$app['app_id'], $roleId],
                );
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->connection->executeQuery('DELETE FROM app_role WHERE role_id IN (27, 28, 29, 30, 31)');
        $this->connection->executeQuery('DELETE FROM roles WHERE id IN (27, 28, 29, 30, 31)');
    }
}
