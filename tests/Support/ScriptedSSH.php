<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\tests\Support;

use App\Facades\SSH;
use App\Support\Testing\SSHFake;
use Illuminate\Contracts\View\View;

/**
 * Vito's SSH fake, answering each script the way a real server would. Everything else behaves as in SSHFake
 * (recorded commands, execWillFail).
 */
class ScriptedSSH extends SSHFake
{
    public const PROBE_PG_AND_MYSQL = <<<'TXT'
        postgresql.client=psql (PostgreSQL) 16.4 (Ubuntu 16.4-0ubuntu0.24.04.2)
        postgresql.server=/usr/lib/postgresql/16/bin/postgres
        postgresql.cluster=16:main:5432:online
        postgresql.active=active
        mysql.server=/usr/sbin/mysqld  Ver 8.4.3 for Linux on x86_64 (MySQL Community Server - GPL)
        mysql.client=mysql  Ver 8.4.3 for Linux on x86_64 (MySQL Community Server - GPL)
        mysql.active=active
        mariadb.active=inactive
        probe.done=1
        TXT;

    public const PROBE_MYSQL_ONLY = <<<'TXT'
        postgresql.server=
        postgresql.active=inactive
        mysql.server=/usr/sbin/mysqld  Ver 8.4.3 for Linux on x86_64 (MySQL Community Server - GPL)
        mysql.client=mysql  Ver 8.4.3 for Linux on x86_64 (MySQL Community Server - GPL)
        mysql.active=active
        mariadb.active=inactive
        probe.done=1
        TXT;

    public const PROBE_EMPTY = <<<'TXT'
        postgresql.server=
        postgresql.active=inactive
        mysql.server=
        mysql.active=inactive
        mariadb.active=inactive
        probe.done=1
        TXT;

    public const PG_DATABASES = <<<'TXT'
         database_name | charset | collation
        ---------------+---------+-----------
         postgres      | UTF8    | C.UTF-8
         template1     | UTF8    | C.UTF-8
         template0     | UTF8    | C.UTF-8
         app_db        | UTF8    | C.UTF-8
        (4 rows)
        TXT;

    public const PG_USERS = "alice|app_db\nbob|\npostgres|app_db,postgres\n";

    public const MYSQL_DATABASES = "database_name\tcharset\tcollation\nmysql\tutf8mb4\tutf8mb4_0900_ai_ci\nshop\tutf8mb4\tutf8mb4_0900_ai_ci\n";

    public const MYSQL_USERS = "User\tHost\tPrivileges\nroot\tlocalhost\tNULL\nshop_user\tlocalhost\tshop\nlonely\t%\tNULL\n";

    public string $probe = self::PROBE_PG_AND_MYSQL;

    private ?string $failOn = null;

    public static function install(string $probe = self::PROBE_PG_AND_MYSQL): self
    {
        $fake = new self;
        $fake->probe = $probe;
        SSH::swap($fake);

        return $fake;
    }

    public function exec(string|View $command, string $log = '', ?int $siteId = null, ?bool $stream = false, ?callable $streamCallback = null, int $timeout = 0): string
    {
        $text = (string) ($command instanceof View ? $command->render() : $command);
        $this->output = $this->answer($text);

        $fail = $this->failOn !== null && str_contains($text, $this->failOn);
        if ($fail) {
            $this->execWillFail = true;
        }

        try {
            return parent::exec($text, $log, $siteId, $stream, $streamCallback, $timeout);
        } finally {
            if ($fail) {
                $this->execWillFail = false;
            }
        }
    }

    /**
     * Fails only the commands containing $needle. SSHFake::execWillFail() takes no filter before Vito 4.3.0.
     */
    public function failOn(string $needle): self
    {
        $this->failOn = $needle;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return array_map(fn (mixed $c): string => (string) $c, $this->commands);
    }

    public function commandContaining(string $needle): ?string
    {
        foreach ($this->commands() as $command) {
            if (str_contains($command, $needle)) {
                return $command;
            }
        }

        return null;
    }

    private function answer(string $command): string
    {
        return match (true) {
            str_contains($command, 'multi-database probe') => $this->probe,
            str_contains($command, 'VITO_MULTI_DATABASE_USERS') => self::PG_USERS,
            str_contains($command, 'pg_encoding_to_char') => self::PG_DATABASES,
            str_contains($command, 'SCHEMA_NAME AS database_name') => self::MYSQL_DATABASES,
            str_contains($command, 'FROM mysql.user u') => self::MYSQL_USERS,
            default => 'Command executed',
        };
    }
}
