<?php

use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\tests\Support\ScriptedSSH;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/../Support/helpers.php';

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    multiDatabaseBoot();
});

test('server pages other than Features run no SSH', function (string $route): void {
    $ssh = ScriptedSSH::install();

    $this->actingAs($this->user)->get(route($route, ['server' => $this->server]))->assertOk();

    expect($ssh->commands())->toBe([]);
})->with(['servers.show', 'server-settings', 'services']);

test('server pages open when the probe fails', function (): void {
    ScriptedSSH::install()->execWillFail();

    $this->actingAs($this->user)->get(route('servers.show', ['server' => $this->server]))->assertOk();
});
