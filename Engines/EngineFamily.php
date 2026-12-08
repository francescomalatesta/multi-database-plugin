<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines;

enum EngineFamily: string
{
    case MYSQL = 'mysql';
    case MARIADB = 'mariadb';
    case POSTGRESQL = 'postgresql';

    public function label(): string
    {
        return match ($this) {
            self::MYSQL => 'MySQL',
            self::MARIADB => 'MariaDB',
            self::POSTGRESQL => 'PostgreSQL',
        };
    }

    public function isMysqlFamily(): bool
    {
        return $this !== self::POSTGRESQL;
    }

    public function usesHost(): bool
    {
        return $this->isMysqlFamily();
    }

    /**
     * @return array{charset: string, collation: string}
     */
    public function defaults(): array
    {
        return match ($this) {
            self::MYSQL => ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_ai_ci'],
            self::MARIADB => ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'],
            self::POSTGRESQL => ['charset' => 'UTF8', 'collation' => 'default'],
        };
    }

    /**
     * Databases Vito hides and the plugin refuses to touch.
     *
     * @return list<string>
     */
    public function systemDatabases(): array
    {
        return match ($this) {
            self::MYSQL, self::MARIADB => ['information_schema', 'performance_schema', 'mysql', 'sys'],
            self::POSTGRESQL => ['template0', 'template1', 'postgres'],
        };
    }

    /**
     * Users Vito hides and the plugin refuses to touch.
     *
     * @return list<string>
     */
    public function systemUsers(): array
    {
        return match ($this) {
            self::MYSQL => ['root', 'mysql.session', 'mysql.sys', 'mysql.infoschema', 'debian-sys-maint'],
            self::MARIADB => ['root', 'mysql', 'mariadb.sys', 'debian-sys-maint'],
            self::POSTGRESQL => ['postgres'],
        };
    }

    /**
     * The command-line client the core scripts use for this engine.
     */
    public function client(): string
    {
        return match ($this) {
            self::MARIADB => 'mariadb',
            default => 'mysql',
        };
    }
}
