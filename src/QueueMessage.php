<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core;

use ErrorException;
use InvalidArgumentException;
use kuaukutsu\queue\core\internal\QueuePayload;
use Throwable;

/**
 * @api
 */
final readonly class QueueMessage
{
    public function __construct(
        public QueueTask $task,
        public QueueContext $context,
    ) {
    }

    /**
     * @return non-empty-string
     * @throws Throwable if a payload cannot be serialized
     */
    public static function makeMessage(QueueTask $task, QueueContext $context): string
    {
        /** @phpstan-var non-empty-string $message A serialized pair always includes the array header. */
        $message = serialize([$task, $context]);

        return $message;
    }

    /**
     * Decode messages exclusively from trusted producers. PHP's class allowlist
     * does not make native deserialization safe for untrusted input.
     *
     * @param list<class-string> $allowedClasses Additional payload classes for PHP serialization
     * @param bool $allowLegacyIgbinary Enable legacy decoding without a class allowlist
     * @throws InvalidArgumentException if the message cannot be decoded or violates the protocol
     */
    public static function makeFromMessage(
        string $message,
        array $allowedClasses = [],
        bool $allowLegacyIgbinary = false,
    ): self {
        $legacyIgbinary = str_starts_with($message, "\x00\x00\x00\x02")
            || str_starts_with($message, "\x00\x00\x00\x01");

        $allowedClasses = [QueueTask::class, QueueContext::class, ...$allowedClasses];
        if ($legacyIgbinary) {
            if ($allowLegacyIgbinary === false) {
                throw new InvalidArgumentException('Legacy igbinary decoding must be enabled for a trusted queue.');
            }

            if (function_exists('igbinary_unserialize')) {
                $decode = igbinary_unserialize(...);
            } else {
                throw new InvalidArgumentException('Legacy igbinary messages require the igbinary extension.');
            }
        } else {
            if (str_starts_with($message, 'a:2:{') === false) {
                throw new InvalidArgumentException('Message must contain a pair of QueueTask and QueueContext.');
            }

            $decode = static fn(string $bytes): mixed => unserialize($bytes, ['allowed_classes' => $allowedClasses]);
        }

        set_error_handler(static function (int $severity, string $message): never {
            throw new ErrorException($message, severity: $severity);
        });

        try {
            $container = $decode($message);

            if (
                is_array($container) === false
                || array_is_list($container) === false
                || count($container) !== 2
                || ($container[0] instanceof QueueTask) === false
                || ($container[1] instanceof QueueContext) === false
            ) {
                throw new InvalidArgumentException('Message must contain a pair of QueueTask and QueueContext.');
            }

            QueuePayload::validateClasses($container, $legacyIgbinary ? null : $allowedClasses);

            return new self($container[0], $container[1]);
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('Cannot decode queue message.', previous: $exception);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @api
     * @return non-empty-string
     */
    public function getIdempotencyKey(): string
    {
        return sprintf('%d.%s', $this->context->attempt, $this->task->getUuid());
    }
}
