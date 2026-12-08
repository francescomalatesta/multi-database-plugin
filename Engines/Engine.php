<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines;

/**
 * A database engine found on a server. The key is unique per server: one engine per family.
 */
final readonly class Engine
{
    public function __construct(
        public string $key,
        public EngineFamily $family,
        public string $version,
        public EngineSource $source,
        public bool $isVitoDefault,
        public ?int $serviceId,
        public bool $running,
    ) {}

    /**
     * The engine Vito manages from its Databases page is never handled by the plugin.
     */
    public function manageable(): bool
    {
        return ! $this->isVitoDefault;
    }

    /**
     * Manageable and running: the engines the actions can target.
     */
    public function usable(): bool
    {
        return $this->manageable() && $this->running;
    }

    public function name(): string
    {
        return trim($this->family->label().' '.$this->version);
    }

    public function label(): string
    {
        $notes = [];
        if ($this->isVitoDefault) {
            $notes[] = 'Vito default';
        } elseif ($this->source === EngineSource::DETECTED) {
            $notes[] = 'detected';
        } else {
            $notes[] = 'managed by Vito';
        }
        if (! $this->running) {
            $notes[] = 'stopped';
        }

        return $this->name().' ('.implode(', ', $notes).')';
    }

    /**
     * @return array{key: string, family: string, version: string, source: string, is_vito_default: bool, service_id: ?int, manageable: bool, running: bool, label: string}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'family' => $this->family->value,
            'version' => $this->version,
            'source' => $this->source->value,
            'is_vito_default' => $this->isVitoDefault,
            'service_id' => $this->serviceId,
            'manageable' => $this->manageable(),
            'running' => $this->running,
            'label' => $this->label(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: (string) $data['key'],
            family: EngineFamily::from((string) $data['family']),
            version: (string) $data['version'],
            source: EngineSource::from((string) $data['source']),
            isVitoDefault: (bool) $data['is_vito_default'],
            serviceId: isset($data['service_id']) ? (int) $data['service_id'] : null,
            running: (bool) $data['running'],
        );
    }
}
