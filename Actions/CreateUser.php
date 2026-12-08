<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions;

use App\DTOs\DynamicField;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\CreateUserOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;

class CreateUser extends BaseAction
{
    public function name(): string
    {
        return 'create-user';
    }

    protected function operation(): string
    {
        return CreateUserOperation::class;
    }

    protected function fields(EngineList $engines): array
    {
        return self::compact([
            ...$this->engineFields($engines),
            DynamicField::make('username')->text()->label('Username')
                ->description('Letters, numbers and underscores, up to 32 characters.'),
            DynamicField::make('password')->passwordWithToggle()->label('Password')
                ->description('At least 8 characters.'),
            $this->hostField($engines),
        ]);
    }
}
