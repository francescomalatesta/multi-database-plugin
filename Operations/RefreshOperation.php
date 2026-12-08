<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Operations;

use App\Exceptions\SSHError;
use App\Models\Server;

/**
 * Re-detects the engines and reloads the databases and users of every manageable running engine.
 * One engine failing does not stop the others.
 */
final class RefreshOperation extends Operation
{
    public function handle(Server $server, array $input = [], bool $confirm = false): array
    {
        $this->engines->forget($server);

        try {
            $list = $this->engines->all($server, fresh: true);
        } catch (SSHError $e) {
            $this->sshFailed($server, $e, 'detecting the database engines');
        }

        $databases = 0;
        $users = 0;
        $failed = [];
        $engines = [];
        foreach ($list->engines as $engine) {
            $row = $engine->toArray();
            if ($engine->usable()) {
                try {
                    $snapshot = $this->engines->snapshot($server, $engine, fresh: true);
                    $databases += count($snapshot['databases']);
                    $users += count($snapshot['users']);
                    $row['databases'] = $snapshot['databases'];
                    $row['users'] = $snapshot['users'];
                } catch (SSHError $e) {
                    $failed[] = $engine->name().': '.$e->getMessage();
                }
            }
            $engines[] = $row;
        }

        $usable = count($list->usable());
        $summary = sprintf(
            '%d %s (%d manageable), %d %s, %d %s.',
            count($list->engines), count($list->engines) === 1 ? 'engine' : 'engines',
            $usable,
            $databases, $databases === 1 ? 'database' : 'databases',
            $users, $users === 1 ? 'user' : 'users',
        );

        return [
            'ok' => $failed === [],
            'message' => $failed === [] ? $summary : $summary.' Failed: '.implode('; ', $failed).' — see server logs.',
            'engines' => $engines,
            'warnings' => $list->warnings,
            'failed' => $failed,
        ];
    }
}
