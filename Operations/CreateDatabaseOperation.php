<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations;

use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\Names;

final class CreateDatabaseOperation extends Operation
{
    public function handle(Server $server, array $input, bool $confirm = false): array
    {
        $engine = $this->engine($server, $input);
        $defaults = $engine->family->defaults();

        $data = $this->validate($input, [
            'name' => Names::database($engine),
            'charset' => Names::charset(),
            'collation' => Names::collation(),
            'user' => Names::username($engine, required: false),
            'password' => ['nullable', 'string', 'min:8', 'max:128'],
            'host' => Names::host(),
            'permission' => ['nullable', 'string', 'in:'.implode(',', Names::PERMISSIONS)],
        ]);
        $data['user'] = ($data['user'] ?? '') === '' ? null : $data['user'];

        $name = (string) $data['name'];
        $charset = (string) (($data['charset'] ?? '') ?: $defaults['charset']);
        $collation = (string) (($data['collation'] ?? '') ?: $defaults['collation']);
        $user = $data['user'];
        $host = $this->host($engine, $data);
        $permission = (string) (($data['permission'] ?? '') ?: 'admin');

        $snapshot = $this->snapshot($server, $engine);
        if ($this->databaseExists($snapshot, $name)) {
            $this->fail('name', "The database \"{$name}\" already exists on {$engine->name()}.");
        }
        $createUser = $user !== null && ! $this->userExists($snapshot, $engine, $user, $host);
        if ($createUser && ($data['password'] ?? null) === null) {
            $this->fail('password', "The password is required to create the user \"{$user}\".");
        }

        $driver = $this->driver($server, $engine);
        $this->mutate($server, 'creating the database', function () use ($driver, $name, $charset, $collation, $user, $host, $permission, $createUser, $data): void {
            $driver->createDatabase($name, $charset, $collation);
            if ($user !== null) {
                if ($createUser) {
                    $driver->createUser($user, (string) $data['password'], $host);
                }
                $driver->link($user, $host, $name, $permission);
            }
        });

        $message = "Database \"{$name}\" created on {$engine->name()}.";
        if ($user !== null) {
            $message .= $createUser
                ? " User \"{$user}\" created with {$permission} permission."
                : " Existing user \"{$user}\" linked with {$permission} permission.";
        }

        return $this->result($engine, $message, [
            'database' => $name,
            'charset' => $charset,
            'collation' => $collation,
            'user' => $user,
            'user_created' => $createUser,
            'permission' => $user !== null ? $permission : null,
        ]);
    }
}
