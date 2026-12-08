<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions;

use App\DTOs\DynamicField;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Engine;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\CreateDatabaseOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;

class CreateDatabase extends BaseAction
{
    public function name(): string
    {
        return 'create-database';
    }

    protected function operation(): string
    {
        return CreateDatabaseOperation::class;
    }

    protected function fields(EngineList $engines): array
    {
        $defaults = implode(' · ', array_map(
            fn (Engine $e): string => "{$e->key}: {$e->family->defaults()['charset']} / {$e->family->defaults()['collation']}",
            $engines->usable()
        ));

        return self::compact([
            ...$this->engineFields($engines),
            DynamicField::make('name')->text()->label('Name')
                ->description('Letters, numbers and underscores.'),
            self::half(DynamicField::make('charset')->text()->label('Charset'))
                ->placeholder('Engine default')
                ->description($defaults !== '' ? 'Leave empty for the engine default ('.$defaults.').' : null),
            self::half(DynamicField::make('collation')->text()->label('Collation'))
                ->placeholder('Engine default'),
            DynamicField::make('user')->text()->label('User (optional)')
                ->description('Created if it does not exist, then linked to the new database.'),
            DynamicField::make('password')->passwordWithToggle()->label('Password')
                ->description('Needed only to create a new user.'),
            $this->hostField($engines),
            self::permissionField(),
        ]);
    }
}
