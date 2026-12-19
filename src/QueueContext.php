<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core;

use InvalidArgumentException;
use kuaukutsu\queue\core\internal\QueuePayload;
use kuaukutsu\queue\core\internal\SerializableDeprecated;
use Serializable;

/**
 * @api
 */
final readonly class QueueContext implements Serializable
{
    use SerializableDeprecated;

    /**
     * @param non-negative-int $attempt Номер попытки, может использоваться при ретраях.
     * @param non-negative-int $timeout seconds. Время на выполнение задачи.
     * @param non-empty-string $routingKey Наименование канала.
     * @param array<non-empty-string, mixed> $external Внешние атрибуты.
     *                             Например, requestId или спеуцифичные для метрик атрибуты.
     */
    private function __construct(
        public int $attempt,
        public int $timeout,
        public string $routingKey,
        public string $createdAt,
        public array $external,
    ) {
    }

    public static function make(SchemaInterface $schema): self
    {
        return new self(
            attempt: 1,
            timeout: 0,
            routingKey: $schema->getRoutingKey(),
            createdAt: gmdate('c'),
            external: [],
        );
    }

    /**
     * @param array<non-empty-string, mixed> $external
     */
    public function withExternal(array $external): self
    {
        return new self(
            attempt: $this->attempt,
            timeout: $this->timeout,
            routingKey: $this->routingKey,
            createdAt: $this->createdAt,
            external: $external,
        );
    }

    /**
     * @param positive-int $timeout
     */
    public function withTimeout(int $timeout): self
    {
        return new self(
            attempt: $this->attempt,
            timeout: $timeout,
            routingKey: $this->routingKey,
            createdAt: $this->createdAt,
            external: $this->external,
        );
    }

    /**
     * @param positive-int|null $attempt
     */
    public function incrAttempt(?int $attempt = null): self
    {
        return new self(
            attempt: $attempt ?? $this->attempt + 1,
            timeout: $this->timeout,
            routingKey: $this->routingKey,
            createdAt: $this->createdAt,
            external: $this->external,
        );
    }

    /**
     * @return array{
     *     attempt: non-negative-int,
     *     timeout: non-negative-int,
     *     routingKey: non-empty-string,
     *     createdAt: string,
     *     external: array<non-empty-string, mixed>,
     * }
     */
    public function __serialize(): array
    {
        return [
            'attempt' => $this->attempt,
            'timeout' => $this->timeout,
            'routingKey' => $this->routingKey,
            'createdAt' => $this->createdAt,
            'external' => $this->external,
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     * @throws InvalidArgumentException if the serialized context has invalid fields
     */
    public function __unserialize(array $data): void
    {
        $attempt = $data['attempt'] ?? null;
        $timeout = $data['timeout'] ?? null;
        $routingKey = $data['routingKey'] ?? null;
        $createdAt = $data['createdAt'] ?? null;
        $external = $data['external'] ?? null;
        if (
            count($data) !== 5
            || is_int($attempt) === false
            || $attempt < 0
            || is_int($timeout) === false
            || $timeout < 0
            || is_string($routingKey) === false
            || $routingKey === ''
            || is_string($createdAt) === false
            || $createdAt === ''
            || is_array($external) === false
        ) {
            throw new InvalidArgumentException('Invalid QueueContext fields.');
        }

        QueuePayload::assertNamedEntries($external);

        $this->attempt = $attempt;
        $this->timeout = $timeout;
        $this->routingKey = $routingKey;
        $this->createdAt = $createdAt;
        $this->external = $external;
    }
}
