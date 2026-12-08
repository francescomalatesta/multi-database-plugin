<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support;

use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineFamily;
use Illuminate\Support\Facades\Cache;

/**
 * Short-lived cache of the engines and their databases/users, so the Features page needs no SSH.
 * Values are plain arrays: they survive plugin updates that change the classes.
 */
class EngineCache
{
    public const TTL = 60;

    public static function enginesKey(int $serverId): string
    {
        return "multi-database:{$serverId}:engines";
    }

    public static function snapshotKey(int $serverId, string $engineKey): string
    {
        return "multi-database:{$serverId}:{$engineKey}:snapshot";
    }

    /**
     * @return array<string, mixed>|null
     */
    public function engines(Server $server): ?array
    {
        $value = Cache::get(self::enginesKey($server->id));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $engines
     */
    public function putEngines(Server $server, array $engines): void
    {
        Cache::put(self::enginesKey($server->id), $engines, self::TTL);
    }

    /**
     * @return array{databases: list<array{name: string, charset: string, collation: string}>, users: list<array{username: string, host: string, databases: list<string>}>}|null
     */
    public function snapshot(Server $server, string $engineKey): ?array
    {
        $value = Cache::get(self::snapshotKey($server->id, $engineKey));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array{databases: list<array{name: string, charset: string, collation: string}>, users: list<array{username: string, host: string, databases: list<string>}>}  $snapshot
     */
    public function putSnapshot(Server $server, string $engineKey, array $snapshot): void
    {
        Cache::put(self::snapshotKey($server->id, $engineKey), $snapshot, self::TTL);
    }

    public function forget(Server $server): void
    {
        $this->forgetServer($server->id);
    }

    public function forgetServer(int $serverId): void
    {
        Cache::forget(self::enginesKey($serverId));
        foreach (EngineFamily::cases() as $family) {
            Cache::forget(self::snapshotKey($serverId, $family->value));
        }
    }

    /**
     * Used on uninstall. Iterates the servers instead of relying on cache tags,
     * which the file and database cache stores do not support.
     */
    public function forgetAll(): void
    {
        Server::query()->select('id')->chunkById(500, function ($servers): void {
            foreach ($servers as $server) {
                $this->forgetServer((int) $server->id);
            }
        });
    }
}
