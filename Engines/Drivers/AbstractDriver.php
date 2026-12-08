<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Drivers;

use App\Exceptions\SSHError;
use App\Models\Server;
use App\Services\Database\Database;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Engine;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\Views;

abstract class AbstractDriver implements EngineDriver
{
    public function __construct(
        protected readonly Server $server,
        protected readonly Engine $engine,
        protected readonly Database $handler,
    ) {}

    public function defaults(): array
    {
        return $this->engine->family->defaults();
    }

    /**
     * @return list<array{name: string, charset: string, collation: string}>
     *
     * @throws SSHError
     */
    public function databases(): array
    {
        $system = $this->engine->family->systemDatabases();
        $databases = [];
        foreach ($this->handler->getDatabases() as $row) {
            $name = (string) ($row[0] ?? '');
            if ($name === '' || in_array($name, $system, true)) {
                continue;
            }
            $databases[] = [
                'name' => $name,
                'charset' => (string) ($row[1] ?? ''),
                'collation' => (string) ($row[2] ?? ''),
            ];
        }

        return $databases;
    }

    /**
     * Runs one of the plugin's own scripts (views/ssh), logged as "multi-database-<log>".
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SSHError
     */
    protected function script(string $view, array $data, string $log): string
    {
        return $this->server->ssh()->exec(Views::make('ssh.'.$view, $data), 'multi-database-'.$log);
    }

    /**
     * @param  list<string>  $databases
     * @return list<string>
     */
    protected function withoutSystemDatabases(array $databases): array
    {
        $system = $this->engine->family->systemDatabases();

        return array_values(array_filter(
            $databases,
            fn (string $db): bool => $db !== '' && strtoupper($db) !== 'NULL' && ! in_array($db, $system, true)
        ));
    }
}
