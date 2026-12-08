<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support;

use App\DTOs\DynamicField;
use App\DTOs\DynamicForm;
use App\Models\Server;
use App\ServerFeatures\Action;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Engine;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineRepository;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\Operation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Base of the Server Feature actions. Vito builds every action of every feature, calling active() and form(),
 * whenever it serialises a server: on the Features page, but also on every other server page (the server is a
 * shared Inertia prop), in server lists and in broadcasts. So active() never uses SSH, and form() probes the
 * server only on the Features page with a cold cache, at most once per page (memoised below). Neither throws.
 */
abstract class BaseAction extends Action
{
    /** Seconds to wait for the probe when a form needs it. */
    public const FORM_PROBE_TIMEOUT = 15;

    /** @var array<int, array{at: float, list: EngineList}> */
    private static array $memo = [];

    /**
     * The action key, as registered in Plugin::ACTIONS.
     */
    abstract public function name(): string;

    /**
     * Destructive or not, every action except Overview and Refresh needs a manageable running engine.
     */
    public function active(): bool
    {
        try {
            $list = $this->repository()->cached($this->server);
        } catch (Throwable $e) {
            report($e);

            return true;
        }

        return $list === null || $list->usable() !== [];
    }

    /**
     * @return class-string<Operation>|null
     */
    protected function operation(): ?string
    {
        return null;
    }

    /**
     * @throws ValidationException
     */
    public function handle(Request $request): void
    {
        $operation = $this->operation();
        if ($operation === null) {
            return;
        }

        $result = app($operation)->handle($this->server, $request->all(), confirm: true);
        $request->session()->flash('success', (string) $result['message']);
    }

    public function form(): ?DynamicForm
    {
        try {
            return DynamicForm::make($this->fields($this->engineList()));
        } catch (Throwable $e) {
            report($e);

            $error = DynamicField::make('form_error')->alert()->options(['type' => 'warning'])
                ->label('Could not prepare this form')
                ->description($e->getMessage());

            try {
                return DynamicForm::make([$error, ...$this->fields(new EngineList([], [], probed: false))]);
            } catch (Throwable) {
                return DynamicForm::make([$error]);
            }
        }
    }

    /**
     * Half width where this Vito supports it (DynamicField::half() is newer than Vito 4.0).
     */
    protected static function half(DynamicField $field): DynamicField
    {
        // @phpstan-ignore function.alreadyNarrowedType (true on the Vito the checks run on, not on older 4.x)
        return method_exists($field, 'half') ? $field->half() : $field;
    }

    /**
     * @return list<DynamicField>
     */
    abstract protected function fields(EngineList $engines): array;

    protected function repository(): EngineRepository
    {
        return app(EngineRepository::class);
    }

    /**
     * The engines: from the cache; on the Features page, from one probe per page load; elsewhere, only the
     * engines Vito manages, without SSH. Never throws.
     */
    protected function engineList(): EngineList
    {
        $id = (int) $this->server->id;
        $memo = self::$memo[$id] ?? null;
        if ($memo !== null && microtime(true) - $memo['at'] < 10) {
            return $memo['list'];
        }

        $repository = $this->repository();
        $list = $repository->cached($this->server);
        if ($list !== null) {
            return $list;
        }

        if (! self::onFeaturesPage()) {
            return $repository->managedOnly($this->server, 'Engines are detected when the Features page opens.');
        }

        $list = $repository->allOrManaged($this->server, self::FORM_PROBE_TIMEOUT);
        self::$memo[$id] = ['at' => microtime(true), 'list' => $list];

        return $list;
    }

    private static function onFeaturesPage(): bool
    {
        $request = app()->bound('request') ? app('request') : null;

        return $request instanceof Request && $request->routeIs('server-features');
    }

    public static function forgetMemo(?Server $server = null): void
    {
        if ($server === null) {
            self::$memo = [];
        } else {
            unset(self::$memo[(int) $server->id]);
        }
    }

    /**
     * The engine select: only manageable, running engines. Vito's select shows the values themselves,
     * so the labels go in the description.
     *
     * @return list<DynamicField>
     */
    protected function engineFields(EngineList $engines): array
    {
        $usable = $engines->usable();
        $fields = [];

        if (! $engines->probed) {
            $fields[] = DynamicField::make('probe_warning')->alert()->options(['type' => 'warning'])
                ->label('The server could not be probed')
                ->description(implode(' ', $engines->warnings).' Only engines Vito manages are listed; fields fall back to plain text.');
        }

        if ($usable === []) {
            $fields[] = DynamicField::make('no_engine')->alert()->options(['type' => 'warning'])
                ->label('No engine to manage')
                ->description(self::noEngineReason($engines));
        }

        $fields[] = DynamicField::make('engine')->select()->label('Engine')
            ->options(array_map(fn (Engine $e): string => $e->key, $usable))
            ->default($usable[0]->key ?? null)
            ->description(implode(' · ', array_map(fn (Engine $e): string => "{$e->key}: {$e->label()}", $usable)) ?: null);

        return $fields;
    }

    public static function noEngineReason(EngineList $engines): string
    {
        if ($engines->engines === []) {
            return 'No database engine was found on this server.';
        }

        $parts = array_map(function (Engine $engine): string {
            if ($engine->isVitoDefault) {
                return "the Vito-managed {$engine->name()} (use Vito's Databases page for it)";
            }

            return "{$engine->name()}, which is not running";
        }, $engines->engines);

        return 'Only '.implode(' and ', $parts).' was found.';
    }

    /**
     * The only usable engine, when there is exactly one: forms can then offer its databases and users as selects.
     */
    protected function singleEngine(EngineList $engines): ?Engine
    {
        $usable = $engines->usable();

        return count($usable) === 1 ? $usable[0] : null;
    }

    /**
     * @return array{databases: list<array{name: string, charset: string, collation: string}>, users: list<array{username: string, host: string, databases: list<string>}>}|null
     */
    protected function cachedSnapshot(?Engine $engine): ?array
    {
        return $engine === null ? null : $this->repository()->cachedSnapshot($this->server, $engine);
    }

    /**
     * A select of the cached databases when one engine is usable and its snapshot is cached, else a text field.
     */
    protected function databaseField(EngineList $engines, string $name = 'name', string $label = 'Database'): DynamicField
    {
        $engine = $this->singleEngine($engines);
        $snapshot = $this->cachedSnapshot($engine);
        if ($snapshot !== null && $snapshot['databases'] !== []) {
            $options = array_map(fn (array $db): string => $db['name'], $snapshot['databases']);

            return DynamicField::make($name)->select()->label($label)->options($options)->default($options[0]);
        }

        return DynamicField::make($name)->text()->label($label)
            ->description($snapshot === null ? 'Run Refresh to pick from a list.' : null);
    }

    protected function usernameField(EngineList $engines): DynamicField
    {
        $engine = $this->singleEngine($engines);
        $snapshot = $this->cachedSnapshot($engine);
        if ($snapshot !== null && $snapshot['users'] !== []) {
            $options = array_values(array_unique(array_map(fn (array $user): string => $user['username'], $snapshot['users'])));

            return DynamicField::make('username')->select()->label('Username')->options($options)->default($options[0]);
        }

        return DynamicField::make('username')->text()->label('Username')
            ->description($snapshot === null ? 'Run Refresh to pick from a list.' : null);
    }

    protected function hostField(EngineList $engines): ?DynamicField
    {
        $hasHosts = $engines->usable() === []
            || array_filter($engines->usable(), fn (Engine $e): bool => $e->family->usesHost()) !== [];

        return $hasHosts
            ? DynamicField::make('host')->text()->label('Host')->default('localhost')
                ->description('MySQL/MariaDB only, ignored by PostgreSQL.')
            : null;
    }

    /**
     * @param  list<DynamicField|null>  $fields
     * @return list<DynamicField>
     */
    protected static function compact(array $fields): array
    {
        return array_values(array_filter($fields));
    }

    protected static function permissionField(string $default = 'admin'): DynamicField
    {
        return DynamicField::make('permission')->select()->label('Permission')
            ->options(Names::PERMISSIONS)->default($default)
            ->description('read: SELECT only · write: read and change data · admin: everything on the database.');
    }
}
