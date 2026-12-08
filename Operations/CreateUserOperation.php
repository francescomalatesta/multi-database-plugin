<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations;

use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\Names;

final class CreateUserOperation extends Operation
{
    public function handle(Server $server, array $input, bool $confirm = false): array
    {
        $engine = $this->engine($server, $input);
        $data = $this->validate($input, [
            'username' => Names::username($engine),
            'password' => Names::password(),
            'host' => Names::host(),
        ]);
        $username = (string) $data['username'];
        $host = $this->host($engine, $data);

        $snapshot = $this->snapshot($server, $engine);
        if ($this->userExists($snapshot, $engine, $username, $host)) {
            $this->fail('username', "The user \"{$this->display($username, $host)}\" already exists on {$engine->name()}.");
        }

        $driver = $this->driver($server, $engine);
        $this->mutate($server, 'creating the user', fn () => $driver->createUser($username, (string) $data['password'], $host));

        return $this->result($engine, "User \"{$this->display($username, $host)}\" created on {$engine->name()}.", [
            'username' => $username,
            'host' => $host,
        ]);
    }

    private function display(string $username, string $host): string
    {
        return $host === '' ? $username : "{$username}@{$host}";
    }
}
