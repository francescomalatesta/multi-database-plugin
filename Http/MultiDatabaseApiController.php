<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Http;

use App\Exceptions\SSHError;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Server;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Engine;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineRepository;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\ChangePasswordOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\CreateDatabaseOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\CreateUserOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\DeleteDatabaseOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\DeleteUserOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\LinkUserOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\Operation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\RefreshOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\UnlinkUserOperation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * REST API of the plugin. Works without the plugin's boot() (cached routes of a disabled plugin):
 * everything is resolved on demand.
 */
class MultiDatabaseApiController extends Controller
{
    public function engines(Request $request, Project $project, Server $server): JsonResponse
    {
        $this->guard($project, $server, 'view');

        try {
            $list = $this->repository()->all($server, fresh: $request->boolean('fresh'));
        } catch (SSHError $e) {
            throw $this->sshError($e);
        }

        return response()->json([
            'data' => array_map(fn (Engine $engine): array => $engine->toArray(), $list->engines),
            'warnings' => $list->warnings,
        ]);
    }

    public function refresh(Project $project, Server $server): JsonResponse
    {
        $this->guard($project, $server, 'update');

        return response()->json(app(RefreshOperation::class)->handle($server, []));
    }

    public function databases(Request $request, Project $project, Server $server, string $engine): JsonResponse
    {
        $this->guard($project, $server, 'view');
        $resolved = $this->readableEngine($server, $engine);

        try {
            $snapshot = $this->repository()->snapshot($server, $resolved, fresh: $request->boolean('fresh'));
        } catch (SSHError $e) {
            throw $this->sshError($e);
        }

        return response()->json(['engine' => $resolved->key, 'data' => $snapshot['databases']]);
    }

    public function users(Request $request, Project $project, Server $server, string $engine): JsonResponse
    {
        $this->guard($project, $server, 'view');
        $resolved = $this->readableEngine($server, $engine);

        try {
            $snapshot = $this->repository()->snapshot($server, $resolved, fresh: $request->boolean('fresh'));
        } catch (SSHError $e) {
            throw $this->sshError($e);
        }

        return response()->json(['engine' => $resolved->key, 'data' => $snapshot['users']]);
    }

    public function createDatabase(Request $request, Project $project, Server $server, string $engine): JsonResponse
    {
        return $this->run(CreateDatabaseOperation::class, $request, $project, $server, ['engine' => $engine]);
    }

    public function deleteDatabase(Request $request, Project $project, Server $server, string $engine, string $database): JsonResponse
    {
        return $this->run(DeleteDatabaseOperation::class, $request, $project, $server, ['engine' => $engine, 'name' => $database]);
    }

    public function createUser(Request $request, Project $project, Server $server, string $engine): JsonResponse
    {
        return $this->run(CreateUserOperation::class, $request, $project, $server, ['engine' => $engine]);
    }

    public function link(Request $request, Project $project, Server $server, string $engine, string $username): JsonResponse
    {
        return $this->run(LinkUserOperation::class, $request, $project, $server, ['engine' => $engine, 'username' => $username]);
    }

    public function unlink(Request $request, Project $project, Server $server, string $engine, string $username): JsonResponse
    {
        return $this->run(UnlinkUserOperation::class, $request, $project, $server, ['engine' => $engine, 'username' => $username]);
    }

    public function changePassword(Request $request, Project $project, Server $server, string $engine, string $username): JsonResponse
    {
        return $this->run(ChangePasswordOperation::class, $request, $project, $server, ['engine' => $engine, 'username' => $username]);
    }

    public function deleteUser(Request $request, Project $project, Server $server, string $engine, string $username): JsonResponse
    {
        return $this->run(DeleteUserOperation::class, $request, $project, $server, ['engine' => $engine, 'username' => $username]);
    }

    /**
     * @param  class-string<Operation>  $operation
     * @param  array<string, string>  $path  path parameters win over body fields of the same name
     */
    private function run(string $operation, Request $request, Project $project, Server $server, array $path): JsonResponse
    {
        $this->guard($project, $server, 'update');

        $input = [...$request->except(['confirm']), ...$path];

        return response()->json(app($operation)->handle($server, $input, confirm: false));
    }

    /**
     * Same policies as Vito's ServerFeatureController, and the project check of the core API controllers.
     */
    private function guard(Project $project, Server $server, string $ability): void
    {
        $this->authorize($ability, $server);

        if ($project->id !== $server->project_id) {
            abort(404, 'Server not found in project');
        }
    }

    /**
     * Read endpoints accept any manageable running engine; the Vito default engine answers 422.
     */
    private function readableEngine(Server $server, string $key): Engine
    {
        try {
            $engine = $this->repository()->find($server, $key) ?? $this->repository()->find($server, $key, fresh: true);
        } catch (SSHError $e) {
            throw $this->sshError($e);
        }

        if ($engine === null) {
            throw ValidationException::withMessages(['engine' => "No \"{$key}\" database engine was found on this server."]);
        }
        if ($engine->isVitoDefault) {
            throw ValidationException::withMessages(['engine' => "{$engine->name()} is Vito's default database engine: use the core databases API for the Vito default engine (projects_servers_databases_* tools)."]);
        }
        if (! $engine->running) {
            throw ValidationException::withMessages(['engine' => "{$engine->name()} is not running on this server."]);
        }

        return $engine;
    }

    private function sshError(SSHError $e): ValidationException
    {
        $detail = Operation::errorDetail($e);

        return ValidationException::withMessages([
            'engine' => 'SSH command failed: '.$e->getMessage().($detail !== '' ? ' ('.$detail.')' : '').' — see server logs.',
        ]);
    }

    private function repository(): EngineRepository
    {
        return app(EngineRepository::class);
    }
}
