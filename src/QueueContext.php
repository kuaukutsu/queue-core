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
     * @var non-negative-int Номер попытки, может использоваться при ретраях.
     */
    public int $attempt;

    /**
     * @var non-negative-int Время на выполнение задачи в секундах.
     */
    public int $timeout;

    /**
     * @var non-empty-string Наименование канала.
     */
    public string $routingKey;

    /**
     * @param array<non-empty-string, mixed> $external Внешние атрибуты.
     *                             Например, requestId или специфичные для метрик атрибуты.
     * @throws InvalidArgumentException if the attempt or timeout is negative or the routing key is empty
     */
    private function __construct(
        int $attempt,
        int $timeout,
        string $routingKey,
        public string $createdAt,
        public array $external,
    ) {
        self::assertValidValues($attempt, $timeout, $routingKey);

        $this->attempt = $attempt;
        $this->timeout = $timeout;
        $this->routingKey = $routingKey;
    }

    /**
     * @throws InvalidArgumentException if the routing key is empty
     */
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
     * @param array<array-key, mixed> $external Top-level keys must be non-empty strings
     * @throws InvalidArgumentException if a top-level external attribute is unnamed
     */
    public function withExternal(array $external): self
    {
        QueuePayload::assertNamedEntries($external);

        return new self(
            attempt: $this->attempt,
            timeout: $this->timeout,
            routingKey: $this->routingKey,
            createdAt: $this->createdAt,
            external: $external,
        );
    }

    /**
     * @param non-negative-int $timeout
     * @throws InvalidArgumentException if the timeout is negative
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
     * An implicit increment at PHP_INT_MAX raises TypeError.
     *
     * @param non-negative-int|null $attempt
     * @throws InvalidArgumentException if the attempt is negative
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
            || is_int($timeout) === false
            || is_string($routingKey) === false
            || is_string($createdAt) === false
            || $createdAt === ''
            || is_array($external) === false
        ) {
            throw new InvalidArgumentException('Invalid QueueContext fields.');
        }

        self::assertValidValues($attempt, $timeout, $routingKey);
        QueuePayload::assertNamedEntries($external);

        $this->attempt = $attempt;
        $this->timeout = $timeout;
        $this->routingKey = $routingKey;
        $this->createdAt = $createdAt;
        $this->external = $external;
    }

    /**
     * @phpstan-assert non-negative-int $attempt
     * @phpstan-assert non-negative-int $timeout
     * @phpstan-assert non-empty-string $routingKey
     * @psalm-assert non-negative-int $attempt
     * @psalm-assert non-negative-int $timeout
     * @psalm-assert non-empty-string $routingKey
     * @throws InvalidArgumentException if the attempt or timeout is negative or the routing key is empty
     */
    private static function assertValidValues(int $attempt, int $timeout, string $routingKey): void
    {
        if ($attempt < 0 || $timeout < 0 || $routingKey === '') {
            throw new InvalidArgumentException('Invalid QueueContext fields.');
        }
    }
}
