<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions;

use App\DTOs\DynamicField;
use App\DTOs\DynamicForm;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineList;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations\RefreshOperation;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class Refresh extends BaseAction
{
    public function name(): string
    {
        return 'refresh';
    }

    public function active(): bool
    {
        return true;
    }

    /**
     * No SSH here: the probe runs when the button is pressed.
     */
    public function form(): ?DynamicForm
    {
        return DynamicForm::make($this->fields(new EngineList([])));
    }

    protected function fields(EngineList $engines): array
    {
        return [
            DynamicField::make('refresh_info')->alert()->options(['type' => 'info'])
                ->label('Refresh')
                ->description('Re-detects engines and reloads databases/users over SSH.'),
        ];
    }

    public function handle(Request $request): void
    {
        self::forgetMemo($this->server);

        try {
            $result = app(RefreshOperation::class)->handle($this->server, []);
        } catch (ValidationException $e) {
            $request->session()->flash('error', collect($e->errors())->flatten()->implode(' '));

            return;
        }

        $request->session()->flash($result['ok'] ? 'success' : 'warning', (string) $result['message']);
    }
}
