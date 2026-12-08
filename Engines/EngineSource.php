<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines;

enum EngineSource: string
{
    /** Installed through Vito: it has a record in the services table. */
    case MANAGED = 'managed';

    /** Found on the server over SSH, installed outside Vito. */
    case DETECTED = 'detected';
}
