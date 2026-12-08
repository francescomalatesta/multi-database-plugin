<?php

/*
 * API routes of the plugin. Named "api.*" with auth:sanctum, so Vito's MCP server exposes each one as a tool.
 * Same middleware as the core API controllers: the "api" group (throttle and SubstituteBindings),
 * auth:sanctum, can-see-project and ability:read|write.
 */

use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Http\MultiDatabaseApiController;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

if (Route::has('api.projects.servers.multi-database.engines')) {
    return; // already in the route cache, or already registered: never register them twice
}

Route::middleware(['api', SubstituteBindings::class, 'auth:sanctum', 'can-see-project'])
    ->prefix('api/projects/{project}/servers/{server}/multi-database')
    ->name('api.projects.servers.multi-database.')
    ->group(function (): void {
        Route::get('engines', [MultiDatabaseApiController::class, 'engines'])
            ->name('engines')->middleware('ability:read');
        Route::post('refresh', [MultiDatabaseApiController::class, 'refresh'])
            ->name('refresh')->middleware('ability:write');
        Route::get('{engine}/databases', [MultiDatabaseApiController::class, 'databases'])
            ->name('databases')->middleware('ability:read');
        Route::post('{engine}/databases', [MultiDatabaseApiController::class, 'createDatabase'])
            ->name('databases.create')->middleware('ability:write');
        Route::delete('{engine}/databases/{database}', [MultiDatabaseApiController::class, 'deleteDatabase'])
            ->name('databases.delete')->middleware('ability:write');
        Route::get('{engine}/users', [MultiDatabaseApiController::class, 'users'])
            ->name('users')->middleware('ability:read');
        Route::post('{engine}/users', [MultiDatabaseApiController::class, 'createUser'])
            ->name('users.create')->middleware('ability:write');
        Route::post('{engine}/users/{username}/link', [MultiDatabaseApiController::class, 'link'])
            ->name('users.link')->middleware('ability:write');
        Route::post('{engine}/users/{username}/unlink', [MultiDatabaseApiController::class, 'unlink'])
            ->name('users.unlink')->middleware('ability:write');
        Route::post('{engine}/users/{username}/password', [MultiDatabaseApiController::class, 'changePassword'])
            ->name('users.password')->middleware('ability:write');
        Route::delete('{engine}/users/{username}', [MultiDatabaseApiController::class, 'deleteUser'])
            ->name('users.delete')->middleware('ability:write');
    });

// Routes added after the application booted are not in the name and action lookups yet.
Route::getRoutes()->refreshNameLookups();
Route::getRoutes()->refreshActionLookups();
