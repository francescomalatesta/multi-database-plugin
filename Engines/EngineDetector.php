<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines;

use App\Enums\ServiceStatus;
use App\Exceptions\SSHError;
use App\Models\Server;
use App\Models\Service;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\Views;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds the database engines on a server: the ones in Vito's services table and the ones the SSH probe sees.
 */
class EngineDetector
{
    public const PROBE_LOG = 'multi-database-probe';

    /**
     * Runs the probe over SSH and merges it with the services table.
     *
     * @throws SSHError
     */
    public function detect(Server $server, int $timeout = 0): EngineList
    {
        $output = $server->ssh()->exec(Views::make('ssh.probe'), self::PROBE_LOG, timeout: $timeout);

        return $this->merge($server, ProbeResult::parse($output));
    }

    /**
     * The engines Vito manages, without SSH: used when the probe cannot run.
     */
    public function managedOnly(Server $server, string $reason): EngineList
    {
        $list = $this->merge($server, null);

        return new EngineList($list->engines, [...$list->warnings, $reason], probed: false);
    }

    public function merge(Server $server, ?ProbeResult $probe): EngineList
    {
        $services = $this->databaseServices($server);
        $default = $this->defaultService($services);
        $probed = $probe->engines ?? [];
        $engines = [];

        foreach ($services as $service) {
            $family = EngineFamily::tryFrom((string) $service->name);
            if ($family === null || isset($engines[$family->value])) {
                continue;
            }

            // MySQL and MariaDB share the probe's slot: what Vito says wins.
            $seen = $probed[$family->value]
                ?? ($family->isMysqlFamily() ? ($probed[EngineFamily::MYSQL->value] ?? $probed[EngineFamily::MARIADB->value] ?? null) : null);

            $engines[$family->value] = new Engine(
                key: $family->value,
                family: $family,
                version: (string) $service->version,
                source: EngineSource::MANAGED,
                isVitoDefault: $default !== null && $service->id === $default->id,
                serviceId: (int) $service->id,
                running: $seen !== null ? $seen['running'] : $service->status === ServiceStatus::READY,
            );
        }

        $managedMysqlFamily = isset($engines[EngineFamily::MYSQL->value]) || isset($engines[EngineFamily::MARIADB->value]);

        foreach ($probed as $familyValue => $info) {
            $family = EngineFamily::from($familyValue);
            if (isset($engines[$family->value]) || ($family->isMysqlFamily() && $managedMysqlFamily)) {
                continue;
            }
            if ($info['version'] === '') {
                continue;
            }

            $engines[$family->value] = new Engine(
                key: $family->value,
                family: $family,
                version: $info['version'],
                source: EngineSource::DETECTED,
                isVitoDefault: false,
                serviceId: null,
                running: $info['running'],
            );
        }

        $order = array_flip(array_map(fn (EngineFamily $f): string => $f->value, EngineFamily::cases()));
        uksort($engines, fn (string $a, string $b): int => $order[$a] <=> $order[$b]);

        return new EngineList(array_values($engines), $probe->warnings ?? []);
    }

    /**
     * @return Collection<int, Service>
     */
    private function databaseServices(Server $server): Collection
    {
        /** @var Collection<int, Service> $services */
        $services = $server->services()->where('type', 'database')->orderBy('id')->get();

        return $services;
    }

    /**
     * The service Server::database() would return, worked out without its side effect:
     * Server::defaultService() saves is_default when no service has it, and the plugin never writes core tables.
     *
     * @param  Collection<int, Service>  $services
     */
    private function defaultService(Collection $services): ?Service
    {
        return $services->first(fn (Service $service): bool => (bool) $service->is_default)
            ?? $services->first(fn (Service $service): bool => in_array($service->status, [ServiceStatus::READY, ServiceStatus::STOPPED], true));
    }
}
