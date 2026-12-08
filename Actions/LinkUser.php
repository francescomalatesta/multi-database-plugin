<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions;

use App\DTOs\DynamicField;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\LinkUserOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;

class LinkUser extends BaseAction
{
    public function name(): string
    {
        return 'link-user';
    }

    protected function operation(): string
    {
        return LinkUserOperation::class;
    }

    protected function fields(EngineList $engines): array
    {
        return self::compact([
            ...$this->engineFields($engines),
            $this->usernameField($engines),
            $this->hostField($engines),
            DynamicField::make('databases')->text()->label('Databases')
                ->description($this->databasesHint($engines, 'Comma-separated database names.')),
            self::permissionField(),
        ]);
    }

    protected function databasesHint(EngineList $engines, string $hint): string
    {
        $snapshot = $this->cachedSnapshot($this->singleEngine($engines));
        if ($snapshot === null || $snapshot['databases'] === []) {
            return $hint;
        }

        return $hint.' Available: '.implode(', ', array_map(fn (array $db): string => $db['name'], $snapshot['databases'])).'.';
    }
}
