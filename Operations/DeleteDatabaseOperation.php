<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations;

use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\Names;

final class DeleteDatabaseOperation extends Operation
{
    public function handle(Server $server, array $input, bool $confirm = false): array
    {
        $engine = $this->engine($server, $input);

        $rules = [
            'name' => Names::database($engine),
            'force' => ['nullable', 'boolean'],
        ];
        if ($confirm) {
            $rules['confirm'] = ['required', 'string'];
        }
        $data = $this->validate($input, $rules);
        $name = (string) $data['name'];

        if ($confirm && $data['confirm'] !== $name) {
            $this->fail('confirm', "Type \"{$name}\" to confirm.");
        }

        $snapshot = $this->engines->cachedSnapshot($server, $engine);
        if ($snapshot !== null && ! $this->databaseExists($snapshot, $name)) {
            $this->fail('name', "The database \"{$name}\" does not exist on {$engine->name()}.");
        }

        $force = (bool) ($data['force'] ?? false) && ! $engine->family->isMysqlFamily();
        $driver = $this->driver($server, $engine);
        $this->mutate($server, 'deleting the database', fn () => $driver->deleteDatabase($name, $force));

        return $this->result($engine, "Database \"{$name}\" deleted from {$engine->name()}.", [
            'database' => $name,
            'force' => $force,
        ]);
    }
}
