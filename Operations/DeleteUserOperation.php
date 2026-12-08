<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations;

use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\Names;

final class DeleteUserOperation extends Operation
{
    public function handle(Server $server, array $input, bool $confirm = false): array
    {
        $engine = $this->engine($server, $input);
        $rules = [
            'username' => Names::username($engine),
            'host' => Names::host(),
        ];
        if ($confirm) {
            $rules['confirm'] = ['required', 'string'];
        }
        $data = $this->validate($input, $rules);
        $username = (string) $data['username'];
        $host = $this->host($engine, $data);

        if ($confirm && $data['confirm'] !== $username) {
            $this->fail('confirm', "Type \"{$username}\" to confirm.");
        }

        $driver = $this->driver($server, $engine);
        $this->mutate($server, 'deleting the user', fn () => $driver->deleteUser($username, $host));

        return $this->result($engine, "User \"{$username}\" deleted from {$engine->name()}.", [
            'username' => $username,
            'host' => $host,
        ]);
    }
}
