<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions;

use App\DTOs\DynamicField;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Engine;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\DeleteDatabaseOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;

class DeleteDatabase extends BaseAction
{
    public function name(): string
    {
        return 'delete-database';
    }

    protected function operation(): string
    {
        return DeleteDatabaseOperation::class;
    }

    protected function fields(EngineList $engines): array
    {
        $postgres = $engines->usable() === []
            || array_filter($engines->usable(), fn (Engine $e): bool => ! $e->family->isMysqlFamily()) !== [];

        return self::compact([
            DynamicField::make('delete_warning')->alert()->options(['type' => 'warning'])
                ->label('This cannot be undone')
                ->description('The database and all its data are deleted from the server.'),
            ...$this->engineFields($engines),
            $this->databaseField($engines),
            $postgres
                ? DynamicField::make('force')->checkbox()->label('Terminate active connections')->default(false)
                    ->description('PostgreSQL only.')
                : null,
            DynamicField::make('confirm')->text()->label('Confirm')
                ->description('Type the database name to confirm.'),
        ]);
    }
}
