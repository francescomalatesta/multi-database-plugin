<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations;

use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\Names;

final class LinkUserOperation extends Operation
{
    public function handle(Server $server, array $input, bool $confirm = false): array
    {
        $engine = $this->engine($server, $input);
        $input['databases'] = Names::list($input['databases'] ?? []);

        $data = $this->validate($input, [
            'username' => Names::username($engine),
            'host' => Names::host(),
            'databases' => ['required', 'array', 'min:1'],
            'databases.*' => Names::database($engine),
            'permission' => Names::permission(),
        ], ['databases' => 'databases']);
        $username = (string) $data['username'];
        $host = $this->host($engine, $data);
        /** @var list<string> $databases */
        $databases = $data['databases'];
        $permission = (string) $data['permission'];

        $snapshot = $this->snapshot($server, $engine);
        if (! $this->userExists($snapshot, $engine, $username, $host)) {
            $this->fail('username', "The user \"{$username}\" does not exist on {$engine->name()}: create it first.");
        }
        $missing = array_values(array_filter($databases, fn (string $db): bool => ! $this->databaseExists($snapshot, $db)));
        if ($missing !== []) {
            $this->fail('databases', 'These databases do not exist on '.$engine->name().': '.implode(', ', $missing).'.');
        }

        $driver = $this->driver($server, $engine);
        $this->mutate($server, 'linking the user', function () use ($driver, $username, $host, $databases, $permission): void {
            foreach ($databases as $database) {
                $driver->link($username, $host, $database, $permission);
            }
        });

        return $this->result($engine, "User \"{$username}\" linked to ".implode(', ', $databases)." with {$permission} permission on {$engine->name()}.", [
            'username' => $username,
            'host' => $host,
            'databases' => $databases,
            'permission' => $permission,
        ]);
    }
}
