<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions;

use App\DTOs\DynamicField;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\UnlinkUserOperation;

class UnlinkUser extends LinkUser
{
    public function name(): string
    {
        return 'unlink-user';
    }

    protected function operation(): string
    {
        return UnlinkUserOperation::class;
    }

    protected function fields(EngineList $engines): array
    {
        return self::compact([
            ...$this->engineFields($engines),
            $this->usernameField($engines),
            $this->hostField($engines),
            DynamicField::make('databases')->text()->label('Databases')
                ->description($this->databasesHint($engines, 'Comma-separated database names. Leave empty to unlink from every database.')),
        ]);
    }
}
