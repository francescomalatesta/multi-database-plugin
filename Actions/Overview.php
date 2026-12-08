<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions;

use App\DTOs\DynamicField;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Engine;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;
use Illuminate\Http\Request;

/**
 * Read-only: the engines, and their databases and users when Refresh has loaded them.
 */
class Overview extends BaseAction
{
    public function name(): string
    {
        return 'overview';
    }

    public function active(): bool
    {
        return true;
    }

    public function handle(Request $request): void
    {
        $request->session()->flash('info', 'Overview is read-only.');
    }

    protected function fields(EngineList $engines): array
    {
        $fields = [];

        foreach ($engines->warnings as $index => $warning) {
            $fields[] = DynamicField::make('warning_'.$index)->alert()->options(['type' => 'warning'])
                ->label('Warning')->description($warning);
        }

        if ($engines->engines === []) {
            $fields[] = DynamicField::make('no_engines')->alert()->options(['type' => 'warning'])
                ->label('No database engine found')
                ->description('Neither Vito nor the SSH probe found MySQL, MariaDB or PostgreSQL on this server.');

            return $fields;
        }

        if ($engines->usable() === []) {
            $fields[] = DynamicField::make('no_usable')->alert()->options(['type' => 'warning'])
                ->label('Nothing to manage')
                ->description(self::noEngineReason($engines));
        }

        foreach ($engines->engines as $engine) {
            $fields[] = $this->engineAlert($engine);
        }

        return $fields;
    }

    private function engineAlert(Engine $engine): DynamicField
    {
        $source = $engine->source->value === 'managed' ? 'installed through Vito' : 'installed outside Vito, found over SSH';
        $lines = [sprintf('Status: %s · %s.', $engine->running ? 'running' : 'stopped', $source)];

        if ($engine->isVitoDefault) {
            $lines[] = "Managed by Vito's Databases page.";
        } elseif (! $engine->running) {
            $lines[] = 'Start the engine to manage it here.';
        } else {
            $snapshot = $this->cachedSnapshot($engine);
            if ($snapshot === null) {
                $lines[] = 'Click Refresh to load databases and users.';
            } else {
                $databases = array_map(
                    fn (array $db): string => trim($db['name'].' · '.$db['charset'].' · '.$db['collation'], ' ·'),
                    $snapshot['databases']
                );
                $users = array_map(
                    fn (array $user): string => ($user['host'] !== '' ? $user['username'].'@'.$user['host'] : $user['username'])
                        .' → '.($user['databases'] === [] ? '(no database)' : implode(', ', $user['databases'])),
                    $snapshot['users']
                );
                $lines[] = 'Databases: '.($databases === [] ? 'none' : implode(' | ', $databases)).'.';
                $lines[] = 'Users: '.($users === [] ? 'none' : implode(' | ', $users)).'.';
            }
        }

        return DynamicField::make('engine_'.$engine->key)->alert()->options(['type' => 'info'])
            ->label($engine->label())
            ->description(implode(' ', $lines));
    }
}
