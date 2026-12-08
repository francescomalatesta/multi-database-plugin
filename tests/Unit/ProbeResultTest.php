<?php

use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\ProbeResult;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\tests\Support\ScriptedSSH;

test('parses PostgreSQL and MySQL', function (): void {
    $probe = ProbeResult::parse(ScriptedSSH::PROBE_PG_AND_MYSQL);

    expect($probe->engines)->toBe([
        'postgresql' => ['version' => '16', 'running' => true],
        'mysql' => ['version' => '8.4', 'running' => true],
    ])->and($probe->warnings)->toBe([]);
});

test('an empty probe finds nothing', function (): void {
    expect(ProbeResult::parse(ScriptedSSH::PROBE_EMPTY)->engines)->toBe([])
        ->and(ProbeResult::parse('')->engines)->toBe([]);
});

test('picks the online cluster on 5432 and warns about the others', function (): void {
    $probe = ProbeResult::parse(implode("\n", [
        'postgresql.cluster=14:main:5433:down',
        'postgresql.cluster=16:main:5432:online',
        'postgresql.cluster=17:main:5434:online',
        'postgresql.active=active',
    ]));

    expect($probe->engines['postgresql'])->toBe(['version' => '16', 'running' => true])
        ->and($probe->warnings)->toHaveCount(1)
        ->and($probe->warnings[0])->toContain('3 PostgreSQL clusters')->toContain('16/main on port 5432');
});

test('without a cluster on 5432 picks the first online one and warns about the port', function (): void {
    $probe = ProbeResult::parse("postgresql.cluster=15:main:5433:down\npostgresql.cluster=17:main:5434:online\n");

    expect($probe->engines['postgresql'])->toBe(['version' => '17', 'running' => true])
        ->and(implode(' ', $probe->warnings))->toContain('port 5434');
});

test('a cluster that is down is not running', function (): void {
    $probe = ProbeResult::parse("postgresql.cluster=16:main:5432:down\npostgresql.active=active\n");

    expect($probe->engines['postgresql'])->toBe(['version' => '16', 'running' => false]);
});

test('reads MariaDB versions from every known format', function (string $raw, string $version): void {
    expect(ProbeResult::mariadbVersion($raw))->toBe($version);
})->with([
    ['mariadbd  Ver 11.4.2-MariaDB-ubu2404 for debian-linux-gnu on x86_64 (mariadb.org binary distribution)', '11.4'],
    ['/usr/sbin/mysqld  Ver 10.11.6-MariaDB-0+deb12u1 for debian-linux-gnu on x86_64 (Debian 12)', '10.11'],
    ['mysql  Ver 15.1 Distrib 10.11.6-MariaDB, for debian-linux-gnu (x86_64) using  EditLine wrapper', '10.11'],
    ['mariadb from 11.8.3-MariaDB, client 15.2 for debian-linux-gnu (x86_64) using  EditLine wrapper', '11.8'],
]);

test('reads MySQL versions', function (string $raw, string $version): void {
    expect(ProbeResult::mysqlVersion($raw))->toBe($version);
})->with([
    ['/usr/sbin/mysqld  Ver 8.4.3 for Linux on x86_64 (MySQL Community Server - GPL)', '8.4'],
    ['mysql  Ver 8.0.40-0ubuntu0.24.04.1 for Linux on x86_64 ((Ubuntu))', '8.0'],
    ['mysqld  Ver 9.7.0 for Linux on aarch64 (MySQL Community Server - GPL)', '9.7'],
]);

test('detects MariaDB from the server binary', function (): void {
    $probe = ProbeResult::parse(implode("\n", [
        'mysql.server=mariadbd  Ver 11.4.2-MariaDB-ubu2404 for debian-linux-gnu on x86_64',
        'mysql.client=mariadb from 11.4.2-MariaDB, client 15.2 for debian-linux-gnu (x86_64)',
        'mysql.active=active',
        'mariadb.active=active',
    ]));

    expect($probe->engines)->toBe(['mariadb' => ['version' => '11.4', 'running' => true]]);
});

test('a client without a server is not an engine', function (): void {
    $probe = ProbeResult::parse("mysql.client=mysql  Ver 8.4.3 for Linux\nmysql.active=inactive\nmariadb.active=inactive\npostgresql.client=psql (PostgreSQL) 16.4\npostgresql.server=\n");

    expect($probe->engines)->toBe([]);
});
