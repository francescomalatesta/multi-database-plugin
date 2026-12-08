<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines;

use App\Exceptions\SSHError;
use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Drivers\DriverFactory;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\EngineCache;

/**
 * Engines and their databases/users, read through the cache.
 */
class EngineRepository
{
    public function __construct(
        private readonly EngineDetector $detector,
        private readonly EngineCache $cache,
        private readonly DriverFactory $drivers,
    ) {}

    /**
     * The cached engines, or null. Never uses SSH: safe for active().
     */
    public function cached(Server $server): ?EngineList
    {
        $data = $this->cache->engines($server);

        return $data === null ? null : EngineList::fromArray($data);
    }

    /**
     * The engines, probing over SSH when the cache is empty or $fresh is true.
     *
     * @throws SSHError
     */
    public function all(Server $server, bool $fresh = false, int $timeout = 0): EngineList
    {
        if (! $fresh && ($cached = $this->cached($server)) !== null) {
            return $cached;
        }

        $list = $this->detector->detect($server, $timeout);
        $this->cache->putEngines($server, $list->toArray());

        return $list;
    }

    /**
     * Like all(), but never throws: when SSH fails it returns the Vito-managed engines with a warning.
     * The fallback is not cached, so the next request tries the probe again.
     */
    public function allOrManaged(Server $server, int $timeout = 0): EngineList
    {
        try {
            return $this->all($server, timeout: $timeout);
        } catch (SSHError $e) {
            return $this->detector->managedOnly($server, 'Could not probe the server over SSH: '.$e->getMessage());
        }
    }

    /**
     * Only the engines Vito manages, without SSH. Not cached.
     */
    public function managedOnly(Server $server, string $reason): EngineList
    {
        return $this->detector->managedOnly($server, $reason);
    }

    /**
     * @throws SSHError
     */
    public function find(Server $server, string $key, bool $fresh = false): ?Engine
    {
        return $this->all($server, $fresh)->find($key);
    }

    /**
     * Databases and users of an engine.
     *
     * @return array{databases: list<array{name: string, charset: string, collation: string}>, users: list<array{username: string, host: string, databases: list<string>}>}
     *
     * @throws SSHError
     */
    public function snapshot(Server $server, Engine $engine, bool $fresh = false): array
    {
        if (! $fresh && ($cached = $this->cache->snapshot($server, $engine->key)) !== null) {
            return $cached;
        }

        $driver = $this->drivers->make($server, $engine);
        $snapshot = [
            'databases' => $driver->databases(),
            'users' => $driver->users(),
        ];
        $this->cache->putSnapshot($server, $engine->key, $snapshot);

        return $snapshot;
    }

    /**
     * @return array{databases: list<array{name: string, charset: string, collation: string}>, users: list<array{username: string, host: string, databases: list<string>}>}|null
     */
    public function cachedSnapshot(Server $server, Engine $engine): ?array
    {
        return $this->cache->snapshot($server, $engine->key);
    }

    public function forget(Server $server): void
    {
        $this->cache->forget($server);
    }
}
