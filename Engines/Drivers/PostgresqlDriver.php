<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Drivers;

/**
 * PostgreSQL. Vito's handler rebuilds privileges from its own database_users table, which knows nothing about
 * engines it does not manage, so linking, unlinking, deleting users and listing users use the plugin's scripts.
 */
class PostgresqlDriver extends AbstractDriver
{
    public function users(): array
    {
        $output = $this->script('postgresql.users', [], 'get-users-list');
        $system = $this->engine->family->systemUsers();
        $users = [];

        foreach (preg_split('/\r?\n/', trim($output)) ?: [] as $line) {
            if (! str_contains($line, '|')) {
                continue;
            }
            [$username, $databases] = array_map('trim', explode('|', $line, 2));
            if ($username === '' || in_array($username, $system, true)) {
                continue;
            }
            $users[] = [
                'username' => $username,
                'host' => '',
                'databases' => $this->withoutSystemDatabases(explode(',', $databases)),
            ];
        }

        return $users;
    }

    public function createDatabase(string $name, string $charset, string $collation): void
    {
        $this->handler->create($name, $charset, $collation);
    }

    public function deleteDatabase(string $name, bool $force = false): void
    {
        if (! $force) {
            $this->handler->delete($name);

            return;
        }

        $this->script('postgresql.drop-database', [
            'name' => $name,
            'major' => (int) explode('.', $this->engine->version)[0],
        ], 'delete-database');
    }

    public function createUser(string $username, string $password, string $host): void
    {
        $this->handler->createUser($username, $password, '');
    }

    public function changePassword(string $username, string $host, string $password): void
    {
        $this->handler->updateUser($username, '', $password);
    }

    public function link(string $username, string $host, string $database, string $permission): void
    {
        $this->script('postgresql.link', [
            'username' => $username,
            'database' => $database,
            'permission' => $permission,
        ], 'link-user');
    }

    /**
     * null unlinks the user from every database it was linked to.
     */
    public function unlink(string $username, string $host, ?array $databases): void
    {
        if ($databases === null) {
            $databases = [];
            foreach ($this->users() as $user) {
                if ($user['username'] === $username) {
                    $databases = $user['databases'];
                }
            }
        }

        $databases = array_values(array_filter(
            $this->withoutSystemDatabases($databases),
            fn (string $db): bool => preg_match('/^[A-Za-z0-9_-]+$/', $db) === 1
        ));
        if ($databases === []) {
            return;
        }

        $this->script('postgresql.unlink', [
            'username' => $username,
            'databases' => $databases,
        ], 'unlink-user');
    }

    public function deleteUser(string $username, string $host): void
    {
        $this->script('postgresql.delete-user', ['username' => $username], 'delete-user');
    }
}
