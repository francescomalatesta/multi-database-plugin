<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Drivers;

use App\Enums\ServiceStatus;
use App\Models\Server;
use App\Models\Service;
use App\Services\Database\Database;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Engine;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineSource;
use InvalidArgumentException;

/**
 * Builds the driver of an engine around Vito's own database handler.
 */
class DriverFactory
{
    public function make(Server $server, Engine $engine): EngineDriver
    {
        $handler = $this->handler($this->service($server, $engine));

        return $engine->family->isMysqlFamily()
            ? new MysqlFamilyDriver($server, $engine, $handler)
            : new PostgresqlDriver($server, $engine, $handler);
    }

    /**
     * The service record for a managed engine, or an unsaved one for a detected engine.
     * Neither is ever saved: the handlers only read name, version and server from it.
     */
    public function service(Server $server, Engine $engine): Service
    {
        if ($engine->source === EngineSource::MANAGED && $engine->serviceId !== null) {
            /** @var Service|null $service */
            $service = $server->services()->whereKey($engine->serviceId)->first();
            if ($service !== null) {
                $service->setRelation('server', $server);

                return $service;
            }
        }

        $service = new Service([
            'server_id' => $server->id,
            'type' => 'database',
            'name' => $engine->family->value,
            'version' => $engine->version,
            'status' => ServiceStatus::READY,
        ]);
        $service->setRelation('server', $server);

        return $service;
    }

    public function handler(Service $service): Database
    {
        $class = config('service.services.'.$service->name.'.handler');
        if (! is_string($class) || ! class_exists($class)) {
            throw new InvalidArgumentException("Vito has no database handler for {$service->name}.");
        }

        $handler = new $class($service);
        if (! $handler instanceof Database) {
            throw new InvalidArgumentException("The handler of {$service->name} is not a database handler.");
        }

        return $handler;
    }
}
