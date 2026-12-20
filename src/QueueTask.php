<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core;

use InvalidArgumentException;
use kuaukutsu\queue\core\internal\QueuePayload;
use kuaukutsu\queue\core\internal\SerializableDeprecated;
use Ramsey\Uuid\Uuid;
use Serializable;

/**
 * @api
 */
final readonly class QueueTask implements Serializable
{
    use SerializableDeprecated;

    /**
     * @var non-empty-string format: UUID
     */
    private string $uuid;

    /**
     * @var class-string<TaskInterface>
     */
    public string $target;

    /**
     * @var array<non-empty-string, mixed>
     */
    public array $arguments;

    /**
     * @param class-string<TaskInterface> $target
     * @param array<array-key, mixed> $arguments Top-level keys must be non-empty strings
     * @throws InvalidArgumentException if the target is empty or a top-level argument is unnamed
     */
    public function __construct(
        string $target,
        array $arguments = [],
    ) {
        self::assertValidTarget($target);
        QueuePayload::assertNamedEntries($arguments);

        $this->uuid = Uuid::uuid7()->toString();
        $this->target = $target;
        $this->arguments = $arguments;
    }

    /**
     * @return non-empty-string
     */
    public function getUuid(): string
    {
        return $this->uuid;
    }

    /**
     * @return array{
     *     uuid: non-empty-string,
     *     target: class-string<TaskInterface>,
     *     arguments: array<non-empty-string, mixed>,
     * }
     */
    public function __serialize(): array
    {
        return [
            'uuid' => $this->uuid,
            'target' => $this->target,
            'arguments' => $this->arguments,
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     * @throws InvalidArgumentException if the serialized task has invalid fields
     */
    public function __unserialize(array $data): void
    {
        $uuid = $data['uuid'] ?? null;
        $target = $data['target'] ?? null;
        $arguments = $data['arguments'] ?? null;
        if (
            count($data) !== 3
            || is_string($uuid) === false
            || $uuid === ''
            || is_string($target) === false
            || is_array($arguments) === false
        ) {
            throw new InvalidArgumentException('Invalid QueueTask fields.');
        }

        self::assertValidTarget($target);
        QueuePayload::assertNamedEntries($arguments);

        // The handler factory resolves and verifies the target when the task executes.
        /** @var class-string<TaskInterface> $target */
        $this->target = $target;
        $this->uuid = $uuid;
        $this->arguments = $arguments;
    }

    /**
     * @throws InvalidArgumentException if the target is empty
     */
    private static function assertValidTarget(string $target): void
    {
        if ($target === '') {
            throw new InvalidArgumentException('Invalid QueueTask fields.');
        }
    }
}
