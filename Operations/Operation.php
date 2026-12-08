<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations;

use App\Exceptions\SSHError;
use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Drivers\DriverFactory;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Drivers\EngineDriver;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Engine;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineRepository;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Shared by the Server Feature actions, the API controller and, through the API, Vito's MCP server:
 * validation and behaviour live here once. Errors are ValidationExceptions, SSH errors on the "engine" field.
 */
abstract class Operation
{
    public function __construct(
        protected readonly EngineRepository $engines,
        protected readonly DriverFactory $drivers,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @param  bool  $confirm  true for the UI: destructive operations ask to retype the name
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    abstract public function handle(Server $server, array $input, bool $confirm = false): array;

    /**
     * The engine named by $input['engine'], if the plugin may manage it and it is running.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    protected function engine(Server $server, array $input): Engine
    {
        $key = $input['engine'] ?? null;
        if (! is_string($key) || $key === '') {
            $this->fail('engine', 'Choose a database engine.');
        }

        try {
            $engine = $this->engines->find($server, $key) ?? $this->engines->find($server, $key, fresh: true);
        } catch (SSHError $e) {
            $this->sshFailed($server, $e, 'detecting the database engines');
        }

        if ($engine === null) {
            $this->fail('engine', "No \"{$key}\" database engine was found on this server.");
        }
        if ($engine->isVitoDefault) {
            $this->fail('engine', "{$engine->name()} is Vito's default database engine: manage it from Vito's Databases page (or the core databases API).");
        }
        if (! $engine->running) {
            $this->fail('engine', "{$engine->name()} is not running on this server.");
        }

        return $engine;
    }

    protected function driver(Server $server, Engine $engine): EngineDriver
    {
        return $this->drivers->make($server, $engine);
    }

    /**
     * Validates and reports errors of list items (databases.0) on the list field (databases),
     * which is the field the form shows.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $attributes
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    protected function validate(array $input, array $rules, array $attributes = []): array
    {
        $names = 'The :attribute may only contain letters, numbers and underscores.';
        $validator = Validator::make($input, $rules, [
            'name.regex' => $names,
            'username.regex' => $names,
            'user.regex' => $names,
            'databases.*.regex' => $names,
        ], $attributes);

        if ($validator->fails()) {
            $messages = [];
            foreach ($validator->errors()->messages() as $field => $fieldMessages) {
                $key = Str::before($field, '.');
                $messages[$key] = array_values(array_unique([...$messages[$key] ?? [], ...$fieldMessages]));
            }
            throw ValidationException::withMessages($messages);
        }

        return $validator->validated();
    }

    /**
     * MySQL and MariaDB users are 'user'@'host'; PostgreSQL has no host.
     *
     * @param  array<string, mixed>  $input
     */
    protected function host(Engine $engine, array $input): string
    {
        if (! $engine->family->usesHost()) {
            return '';
        }
        $host = $input['host'] ?? null;

        return is_string($host) && trim($host) !== '' ? trim($host) : 'localhost';
    }

    /**
     * @return array{databases: list<array{name: string, charset: string, collation: string}>, users: list<array{username: string, host: string, databases: list<string>}>}
     *
     * @throws ValidationException
     */
    protected function snapshot(Server $server, Engine $engine): array
    {
        try {
            return $this->engines->snapshot($server, $engine);
        } catch (SSHError $e) {
            $this->sshFailed($server, $e, 'reading databases and users');
        }
    }

    /**
     * @param  array{databases: list<array{name: string, charset: string, collation: string}>, users: list<array{username: string, host: string, databases: list<string>}>}  $snapshot
     */
    protected function databaseExists(array $snapshot, string $name): bool
    {
        foreach ($snapshot['databases'] as $database) {
            if ($database['name'] === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{databases: list<array{name: string, charset: string, collation: string}>, users: list<array{username: string, host: string, databases: list<string>}>}  $snapshot
     */
    protected function userExists(array $snapshot, Engine $engine, string $username, string $host): bool
    {
        foreach ($snapshot['users'] as $user) {
            if ($user['username'] === $username && (! $engine->family->usesHost() || $user['host'] === $host)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Runs a mutation over SSH and clears the cache whatever happens.
     *
     * @throws ValidationException
     */
    protected function mutate(Server $server, string $doing, callable $mutation): void
    {
        try {
            $mutation();
        } catch (SSHError $e) {
            $this->sshFailed($server, $e, $doing);
        } finally {
            $this->engines->forget($server);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function result(Engine $engine, string $message, array $details = []): array
    {
        return ['ok' => true, 'message' => $message, 'engine' => $engine->key, ...$details];
    }

    /**
     * @throws ValidationException
     */
    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /**
     * @throws ValidationException
     */
    protected function sshFailed(Server $server, SSHError $e, string $doing): never
    {
        $this->engines->forget($server);
        $detail = self::errorDetail($e);

        $this->fail('engine', 'SSH command failed while '.$doing.': '.$e->getMessage()
            .($detail !== '' ? ' ('.$detail.')' : '').' — see server logs.');
    }

    /**
     * The error lines of the failed command's log (e.g. psql's "ERROR: database ... is being accessed by other users").
     */
    public static function errorDetail(SSHError $e): string
    {
        try {
            $log = $e->getLog();
            if ($log === null || $log->is_remote) {
                return '';
            }
            $lines = preg_split('/\r?\n/', (string) $log->getContent(40)) ?: [];
            $errors = array_filter(
                array_map('trim', $lines),
                fn (string $line): bool => $line !== '' && ! str_contains($line, 'VITO_SSH_ERROR') && preg_match('/\b(ERROR|FATAL)\b/', $line) === 1
            );

            return Str::limit(implode(' ', array_slice(array_values($errors), -2)), 300);
        } catch (Throwable) {
            return '';
        }
    }
}
