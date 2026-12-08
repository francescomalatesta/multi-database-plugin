<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions;

use App\DTOs\DynamicField;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\ChangePasswordOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;

class ChangePassword extends BaseAction
{
    public function name(): string
    {
        return 'change-password';
    }

    protected function operation(): string
    {
        return ChangePasswordOperation::class;
    }

    protected function fields(EngineList $engines): array
    {
        return self::compact([
            ...$this->engineFields($engines),
            $this->usernameField($engines),
            $this->hostField($engines),
            DynamicField::make('password')->passwordWithToggle()->label('New password')
                ->description('At least 8 characters.'),
        ]);
    }
}
