<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Drivers;

use App\Exceptions\SSHError;

/**
 * Operations on one engine. Names are validated before they reach a driver (Support\Names).
 * Every method may throw SSHError.
 */
interface EngineDriver
{
    /**
     * @return list<array{name: string, charset: string, collation: string}>
     *
     * @throws SSHError
     */
    public function databases(): array;

    /**
     * @return list<array{username: string, host: string, databases: list<string>}>
     *
     * @throws SSHError
     */
    public function users(): array;

    /**
     * @throws SSHError
     */
    public function createDatabase(string $name, string $charset, string $collation): void;

    /**
     * @throws SSHError
     */
    public function deleteDatabase(string $name, bool $force = false): void;

    /**
     * @throws SSHError
     */
    public function createUser(string $username, string $password, string $host): void;

    /**
     * @throws SSHError
     */
    public function changePassword(string $username, string $host, string $password): void;

    /**
     * @throws SSHError
     */
    public function link(string $username, string $host, string $database, string $permission): void;

    /**
     * @param  list<string>|null  $databases  null = every database
     *
     * @throws SSHError
     */
    public function unlink(string $username, string $host, ?array $databases): void;

    /**
     * @throws SSHError
     */
    public function deleteUser(string $username, string $host): void;

    /**
     * @return array{charset: string, collation: string}
     */
    public function defaults(): array;
}
