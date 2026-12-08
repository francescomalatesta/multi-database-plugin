<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Drivers;

/**
 * MySQL and MariaDB: everything goes through Vito's handler, except unlinking from some databases only.
 */
class MysqlFamilyDriver extends AbstractDriver
{
    public function users(): array
    {
        $system = $this->engine->family->systemUsers();
        $users = [];
        foreach ($this->handler->getUsers() as $row) {
            $username = (string) ($row[0] ?? '');
            if ($username === '' || in_array($username, $system, true)) {
                continue;
            }
            $users[] = [
                'username' => $username,
                'host' => (string) ($row[1] ?? ''),
                'databases' => $this->withoutSystemDatabases(explode(',', (string) ($row[2] ?? ''))),
            ];
        }

        return $users;
    }

    public function createDatabase(string $name, string $charset, string $collation): void
    {
        $this->handler->create($name, $charset, $collation);
    }

    /**
     * MySQL has no "force": open connections do not block DROP DATABASE.
     */
    public function deleteDatabase(string $name, bool $force = false): void
    {
        $this->handler->delete($name);
    }

    public function createUser(string $username, string $password, string $host): void
    {
        $this->handler->createUser($username, $password, $host);
    }

    public function changePassword(string $username, string $host, string $password): void
    {
        $this->handler->updateUser($username, $host, $password);
    }

    /**
     * Vito's link script revokes the user's privileges on the database, then grants the new ones.
     */
    public function link(string $username, string $host, string $database, string $permission): void
    {
        $this->handler->link($username, $host, [$database], $permission);
    }

    /**
     * null: Vito's unlink script, which revokes every privilege of the user.
     * A list: revoke only on those databases.
     */
    public function unlink(string $username, string $host, ?array $databases): void
    {
        if ($databases === null) {
            $this->handler->unlink($username, $host);

            return;
        }

        $this->script('mysql.unlink', [
            'client' => $this->engine->family->client(),
            'username' => $username,
            'host' => $host,
            'databases' => $databases,
        ], 'unlink-user');
    }

    public function deleteUser(string $username, string $host): void
    {
        $this->handler->deleteUser($username, $host);
    }
}
