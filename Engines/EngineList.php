<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines;

/**
 * The engines found on a server, with the warnings the Overview shows.
 */
final readonly class EngineList
{
    /**
     * @param  list<Engine>  $engines
     * @param  list<string>  $warnings
     */
    public function __construct(
        public array $engines,
        public array $warnings = [],
        public bool $probed = true,
    ) {}

    public function find(string $key): ?Engine
    {
        foreach ($this->engines as $engine) {
            if ($engine->key === $key) {
                return $engine;
            }
        }

        return null;
    }

    /**
     * @return list<Engine>
     */
    public function manageable(): array
    {
        return array_values(array_filter($this->engines, fn (Engine $engine): bool => $engine->manageable()));
    }

    /**
     * @return list<Engine>
     */
    public function usable(): array
    {
        return array_values(array_filter($this->engines, fn (Engine $engine): bool => $engine->usable()));
    }

    /**
     * @return array{engines: list<array<string, mixed>>, warnings: list<string>, probed: bool}
     */
    public function toArray(): array
    {
        return [
            'engines' => array_map(fn (Engine $engine): array => $engine->toArray(), $this->engines),
            'warnings' => $this->warnings,
            'probed' => $this->probed,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            array_values(array_map(fn (array $engine): Engine => Engine::fromArray($engine), (array) ($data['engines'] ?? []))),
            array_values(array_map('strval', (array) ($data['warnings'] ?? []))),
            (bool) ($data['probed'] ?? true),
        );
    }
}
