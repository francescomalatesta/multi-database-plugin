<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations;

use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\Names;

final class ChangePasswordOperation extends Operation
{
    public function handle(Server $server, array $input, bool $confirm = false): array
    {
        $engine = $this->engine($server, $input);
        $data = $this->validate($input, [
            'username' => Names::username($engine),
            'host' => Names::host(),
            'password' => Names::password(),
        ]);
        $username = (string) $data['username'];
        $host = $this->host($engine, $data);

        $snapshot = $this->snapshot($server, $engine);
        if (! $this->userExists($snapshot, $engine, $username, $host)) {
            $this->fail('username', "The user \"{$username}\" does not exist on {$engine->name()}.");
        }

        $driver = $this->driver($server, $engine);
        $this->mutate($server, 'changing the password', fn () => $driver->changePassword($username, $host, (string) $data['password']));

        return $this->result($engine, "Password of \"{$username}\" changed on {$engine->name()}.", [
            'username' => $username,
            'host' => $host,
        ]);
    }
}
