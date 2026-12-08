<?php

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Services\Database\Postgresql;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineDetector;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineRepository;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineSource;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\ProbeResult;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\tests\Support\ScriptedSSH;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/../Support/helpers.php';

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    multiDatabaseBoot();
});

test('PostgreSQL found next to the Vito-managed MySQL is detected and manageable', function (): void {
    ScriptedSSH::install(ScriptedSSH::PROBE_PG_AND_MYSQL);
    $before = multiDatabaseCoreCounts($this->server);

    $list = app(EngineDetector::class)->detect($this->server);

    expect($list->engines)->toHaveCount(2);
    $mysql = $list->find('mysql');
    $postgres = $list->find('postgresql');

    expect($mysql->source)->toBe(EngineSource::MANAGED)
        ->and($mysql->isVitoDefault)->toBeTrue()
        ->and($mysql->manageable())->toBeFalse()
        ->and($mysql->version)->toBe('8.4')
        ->and($postgres->source)->toBe(EngineSource::DETECTED)
        ->and($postgres->isVitoDefault)->toBeFalse()
        ->and($postgres->usable())->toBeTrue()
        ->and($postgres->version)->toBe('16')
        ->and($postgres->label())->toBe('PostgreSQL 16 (detected)')
        ->and(multiDatabaseCoreCounts($this->server))->toBe($before);
});

test('MySQL found next to a Vito-managed PostgreSQL is manageable', function (): void {
    $this->server->services()->where('type', 'database')->delete();
    $this->server->services()->create([
        'type' => 'database', 'name' => Postgresql::id(), 'version' => '16',
        'status' => ServiceStatus::READY, 'is_default' => true,
    ]);
    ScriptedSSH::install(ScriptedSSH::PROBE_PG_AND_MYSQL);

    $list = app(EngineDetector::class)->detect($this->server);

    expect($list->find('postgresql')->isVitoDefault)->toBeTrue()
        ->and($list->find('postgresql')->source)->toBe(EngineSource::MANAGED)
        ->and($list->find('mysql')->source)->toBe(EngineSource::DETECTED)
        ->and($list->find('mysql')->usable())->toBeTrue();
});

test('an empty probe leaves only the managed engines', function (): void {
    ScriptedSSH::install(ScriptedSSH::PROBE_EMPTY);

    $list = app(EngineDetector::class)->detect($this->server);

    expect(array_map(fn ($e) => $e->key, $list->engines))->toBe(['mysql'])
        ->and($list->usable())->toBe([]);
});

test('a managed engine keeps its service id and takes running from the probe', function (): void {
    $service = $this->server->services()->where('type', 'database')->first();

    $list = app(EngineDetector::class)->merge($this->server, ProbeResult::parse("mysql.server=mysqld  Ver 8.4.3\nmysql.active=inactive\n"));

    expect($list->find('mysql')->serviceId)->toBe($service->id)
        ->and($list->find('mysql')->running)->toBeFalse();
});

test('detecting the default never writes is_default, unlike Server::database()', function (): void {
    $this->server->services()->where('type', 'database')->update(['is_default' => false]);
    ScriptedSSH::install(ScriptedSSH::PROBE_MYSQL_ONLY);

    $list = app(EngineDetector::class)->detect($this->server);

    expect($list->find('mysql')->isVitoDefault)->toBeTrue()
        ->and(Service::query()->where('is_default', true)->where('type', 'database')->count())->toBe(0);
});

test('when the probe fails, the repository falls back to the managed engines without caching', function (): void {
    ScriptedSSH::install()->execWillFail();

    $list = app(EngineRepository::class)->allOrManaged($this->server);

    expect($list->probed)->toBeFalse()
        ->and(array_map(fn ($e) => $e->key, $list->engines))->toBe(['mysql'])
        ->and(app(EngineRepository::class)->cached($this->server))->toBeNull();
});

test('the engines are cached: a second read runs no SSH', function (): void {
    $ssh = ScriptedSSH::install();
    $repository = app(EngineRepository::class);

    $repository->all($this->server);
    $count = count($ssh->commands());
    $repository->all($this->server);

    expect(count($ssh->commands()))->toBe($count)
        ->and($repository->cached($this->server)?->find('postgresql'))->not->toBeNull();
});
