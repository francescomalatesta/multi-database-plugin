<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines;

/**
 * What the SSH probe (views/ssh/probe.blade.php) found, parsed from its key=value lines.
 */
final readonly class ProbeResult
{
    /**
     * @param  array<string, array{version: string, running: bool}>  $engines  keyed by family value
     * @param  list<string>  $warnings
     */
    public function __construct(
        public array $engines,
        public array $warnings = [],
    ) {}

    public static function parse(string $output): self
    {
        /** @var array<string, list<string>> $values */
        $values = [];
        foreach (preg_split('/\r?\n/', $output) ?: [] as $line) {
            $line = trim($line);
            if (! preg_match('/^([a-z]+\.[a-z_]+)=(.*)$/', $line, $match)) {
                continue;
            }
            $values[$match[1]][] = trim($match[2]);
        }

        $first = fn (string $key): string => $values[$key][0] ?? '';
        $engines = [];
        $warnings = [];

        // PostgreSQL: a server is there when a cluster exists or the server binaries are installed.
        $clusters = self::parseClusters($values['postgresql.cluster'] ?? []);
        if ($clusters !== [] || $first('postgresql.server') !== '') {
            $chosen = self::chooseCluster($clusters);
            if ($chosen !== null) {
                $version = $chosen['version'];
                $running = $chosen['status'] === 'online';
                if (count($clusters) > 1) {
                    $warnings[] = sprintf(
                        'Found %d PostgreSQL clusters (%s): the plugin manages %s/%s on port %d.',
                        count($clusters),
                        implode(', ', array_map(fn (array $c): string => "{$c['version']}/{$c['name']}:{$c['port']} {$c['status']}", $clusters)),
                        $chosen['version'],
                        $chosen['name'],
                        $chosen['port'],
                    );
                }
                if ($chosen['port'] !== 5432) {
                    $warnings[] = "The PostgreSQL cluster {$chosen['version']}/{$chosen['name']} listens on port {$chosen['port']}, but the scripts connect to the default port 5432.";
                }
            } else {
                $version = self::major(self::firstVersion($first('postgresql.server')) ?: self::firstVersion($first('postgresql.client')));
                $running = $first('postgresql.active') === 'active';
            }
            $engines[EngineFamily::POSTGRESQL->value] = ['version' => $version, 'running' => $running];
        }

        // MySQL / MariaDB: they cannot be installed side by side, so there is at most one of them.
        $server = $first('mysql.server');
        $client = $first('mysql.client');
        $mysqlActive = $first('mysql.active') === 'active';
        $mariadbActive = $first('mariadb.active') === 'active';
        if ($server !== '' || $mysqlActive || $mariadbActive) {
            $raw = $server !== '' ? $server : $client;
            $isMariadb = stripos($raw, 'mariadb') !== false || $mariadbActive;
            $family = $isMariadb ? EngineFamily::MARIADB : EngineFamily::MYSQL;
            $engines[$family->value] = [
                'version' => $isMariadb ? self::mariadbVersion($raw) : self::mysqlVersion($raw),
                'running' => $mysqlActive || $mariadbActive,
            ];
        }

        return new self($engines, $warnings);
    }

    /**
     * "mysqld  Ver 8.4.3 for Linux on x86_64 (MySQL Community Server - GPL)" => "8.4"
     */
    public static function mysqlVersion(string $raw): string
    {
        if (preg_match('/Ver\s+(\d+\.\d+)/i', $raw, $match)) {
            return $match[1];
        }

        return self::firstVersion($raw);
    }

    /**
     * "mariadbd  Ver 11.4.2-MariaDB-ubu2404 for debian-linux-gnu" => "11.4"
     * "mysql  Ver 15.1 Distrib 10.11.6-MariaDB, for debian-linux-gnu" => "10.11"
     * "mariadb from 11.8.3-MariaDB, client 15.2 for debian-linux-gnu" => "11.8"
     */
    public static function mariadbVersion(string $raw): string
    {
        if (preg_match('/(\d+\.\d+)(?:\.\d+)?-MariaDB/i', $raw, $match)) {
            return $match[1];
        }

        return self::firstVersion($raw);
    }

    private static function firstVersion(string $raw): string
    {
        return preg_match('/(\d+(?:\.\d+)?)/', $raw, $match) ? $match[1] : '';
    }

    private static function major(string $version): string
    {
        return $version === '' ? '' : explode('.', $version)[0];
    }

    /**
     * Lines "16:main:5432:online" from pg_lsclusters.
     *
     * @param  list<string>  $lines
     * @return list<array{version: string, name: string, port: int, status: string}>
     */
    private static function parseClusters(array $lines): array
    {
        $clusters = [];
        foreach ($lines as $line) {
            $parts = explode(':', $line);
            if (count($parts) < 4 || ! is_numeric($parts[2])) {
                continue;
            }
            $clusters[] = [
                'version' => self::major($parts[0]),
                'name' => $parts[1],
                'port' => (int) $parts[2],
                'status' => strtolower($parts[3]),
            ];
        }

        return $clusters;
    }

    /**
     * The online cluster on port 5432, else the first online one, else the first one.
     *
     * @param  list<array{version: string, name: string, port: int, status: string}>  $clusters
     * @return array{version: string, name: string, port: int, status: string}|null
     */
    private static function chooseCluster(array $clusters): ?array
    {
        $online = array_values(array_filter($clusters, fn (array $c): bool => $c['status'] === 'online'));
        foreach ($online as $cluster) {
            if ($cluster['port'] === 5432) {
                return $cluster;
            }
        }

        return $online[0] ?? $clusters[0] ?? null;
    }
}
