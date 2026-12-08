<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations;

use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\Names;

final class UnlinkUserOperation extends Operation
{
    public function handle(Server $server, array $input, bool $confirm = false): array
    {
        $engine = $this->engine($server, $input);
        $input['databases'] = Names::list($input['databases'] ?? []);

        $data = $this->validate($input, [
            'username' => Names::username($engine),
            'host' => Names::host(),
            'databases' => ['array'],
            'databases.*' => Names::database($engine),
        ]);
        $username = (string) $data['username'];
        $host = $this->host($engine, $data);
        /** @var list<string> $databases */
        $databases = $data['databases'] ?? [];

        $driver = $this->driver($server, $engine);
        $this->mutate($server, 'unlinking the user', fn () => $driver->unlink($username, $host, $databases === [] ? null : $databases));

        $from = $databases === [] ? 'every database' : implode(', ', $databases);

        return $this->result($engine, "User \"{$username}\" unlinked from {$from} on {$engine->name()}.", [
            'username' => $username,
            'host' => $host,
            'databases' => $databases === [] ? null : $databases,
        ]);
    }
}
