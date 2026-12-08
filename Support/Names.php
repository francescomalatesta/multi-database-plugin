<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support;

use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\Engine;
use Closure;

/**
 * Validation rules for names. The core scripts put names straight into SQL, so these rules are what keeps
 * the SQL safe: they run before any script is rendered.
 */
final class Names
{
    public const NAME_PATTERN = '/^[A-Za-z0-9_]+$/';

    public const HOST_PATTERN = '/^[A-Za-z0-9.%_:-]+$/';

    public const PERMISSIONS = ['read', 'write', 'admin'];

    /**
     * @return list<mixed>
     */
    public static function database(?Engine $engine): array
    {
        return [
            'required', 'string', 'max:63', 'regex:'.self::NAME_PATTERN,
            self::notSystem($engine, 'database'),
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function username(?Engine $engine, bool $required = true): array
    {
        return [
            $required ? 'required' : 'nullable', 'string', 'max:32', 'regex:'.self::NAME_PATTERN,
            self::notSystem($engine, 'user'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function password(): array
    {
        return ['required', 'string', 'min:8', 'max:128'];
    }

    /**
     * @return list<string>
     */
    public static function host(): array
    {
        return ['nullable', 'string', 'max:255', 'regex:'.self::HOST_PATTERN];
    }

    /**
     * @return list<string>
     */
    public static function permission(): array
    {
        return ['required', 'string', 'in:'.implode(',', self::PERMISSIONS)];
    }

    /**
     * @return list<string>
     */
    public static function charset(): array
    {
        return ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'];
    }

    /**
     * @return list<string>
     */
    public static function collation(): array
    {
        return ['nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9_.@-]+$/'];
    }

    public static function isSystemDatabase(Engine $engine, string $name): bool
    {
        return in_array(strtolower($name), $engine->family->systemDatabases(), true);
    }

    public static function isSystemUser(Engine $engine, string $name): bool
    {
        return in_array(strtolower($name), $engine->family->systemUsers(), true);
    }

    /**
     * Splits "a, b c" or ['a', 'b'] into a clean list: Vito's form sends the tags field as text.
     *
     * @return list<string>
     */
    public static function list(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value) ?: [];
        }
        if (! is_array($value)) {
            return [];
        }

        $items = array_map(fn (mixed $item): string => trim((string) (is_scalar($item) ? $item : '')), $value);

        return array_values(array_unique(array_filter($items, fn (string $item): bool => $item !== '')));
    }

    private static function notSystem(?Engine $engine, string $kind): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($engine, $kind): void {
            if ($engine === null || ! is_string($value)) {
                return;
            }
            $system = $kind === 'database' ? self::isSystemDatabase($engine, $value) : self::isSystemUser($engine, $value);
            if ($system) {
                $fail("\"{$value}\" is a system {$kind} of {$engine->family->label()} and cannot be changed by the plugin.");
            }
        };
    }
}
