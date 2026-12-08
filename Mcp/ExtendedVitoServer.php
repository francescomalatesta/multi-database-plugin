<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Mcp;

use App\Mcp\Servers\VitoServer;
use App\Mcp\Tools\ApiRouteTool;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route as Router;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Vito's MCP server, plus OpenAPI descriptions and input schemas for the plugin's tools.
 *
 * VitoServer reads a fixed list of OpenAPI files, so the plugin's routes would become tools with path
 * parameters only. This subclass rebuilds those tools with Mcp/openapi.yaml. Any failure keeps the tools
 * parent::boot() built: the plugin must never break Vito's MCP server.
 */
class ExtendedVitoServer extends VitoServer
{
    public const ROUTE_PREFIX = 'api.projects.servers.multi-database.';

    public const TOOL_PREFIX = 'projects_servers_multi_database_';

    protected function boot(): void
    {
        parent::boot();

        try {
            $this->addSchemas();
        } catch (Throwable $e) {
            Log::warning('multi-database: could not add the plugin\'s MCP schemas: '.$e->getMessage());
        }
    }

    private function addSchemas(): void
    {
        $operations = static::operations();
        $tools = [];
        $seen = [];

        foreach ($this->tools as $tool) {
            if ($tool instanceof ApiRouteTool && str_starts_with($tool->name(), self::TOOL_PREFIX)) {
                continue;
            }
            $tools[] = $tool;
        }

        foreach (Router::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            $name = (string) $route->getName();
            if (! str_starts_with($name, self::ROUTE_PREFIX) || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $tools[] = new ApiRouteTool($route, $operations[self::operationKey($route->methods()[0], $route->uri())] ?? []);
        }

        $this->tools = $tools;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function operations(): array
    {
        $spec = Yaml::parseFile(__DIR__.'/openapi.yaml');
        $operations = [];
        foreach ($spec['paths'] ?? [] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (is_array($operation)) {
                    $operations[self::operationKey(strtoupper((string) $method), (string) $path)] = $operation;
                }
            }
        }

        return $operations;
    }

    /**
     * Same key as VitoServer::operationKey(), which is private.
     */
    public static function operationKey(string $method, string $uri): string
    {
        return strtoupper($method).' '.preg_replace('/\{[^}]+}/', '{}', trim($uri, '/'));
    }
}
