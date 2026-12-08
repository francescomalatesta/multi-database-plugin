<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions;

use App\DTOs\DynamicField;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\DeleteUserOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;

class DeleteUser extends BaseAction
{
    public function name(): string
    {
        return 'delete-user';
    }

    protected function operation(): string
    {
        return DeleteUserOperation::class;
    }

    protected function fields(EngineList $engines): array
    {
        return self::compact([
            DynamicField::make('delete_warning')->alert()->options(['type' => 'warning'])
                ->label('This cannot be undone')
                ->description('On PostgreSQL, objects the user owns are handed to postgres before the user is dropped.'),
            ...$this->engineFields($engines),
            $this->usernameField($engines),
            $this->hostField($engines),
            DynamicField::make('confirm')->text()->label('Confirm')
                ->description('Type the username to confirm.'),
        ]);
    }
}
