<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\internal;

use __PHP_Incomplete_Class;
use InvalidArgumentException;
use ReflectionReference;
use WeakMap;

/**
 * @internal
 */
final class QueuePayload
{
    /**
     * @param array<array-key, mixed> $payload
     * @param list<class-string>|null $allowedClasses
     * @throws InvalidArgumentException if a payload class is unavailable or not allowed
     */
    public static function validateClasses(array $payload, ?array $allowedClasses): void
    {
        $classNames = $allowedClasses === null
            ? null
            : array_fill_keys(array_map(strtolower(...), $allowedClasses), true);
        $objects = new WeakMap();
        $references = [];
        $pending = [$payload];

        while ($pending !== []) {
            $data = array_pop($pending);
            foreach ($data as $key => $value) {
                if (is_object($value) && isset($objects[$value]) === false) {
                    $pending[] = self::objectProperties($value, $classNames);
                    // WeakMap's presence check needs a non-null value.
                    $objects[$value] = [];
                }

                if (is_array($value) === false) {
                    continue;
                }

                // PHP arrays can form cycles through references.
                $id = ReflectionReference::fromArrayElement($data, $key)?->getId();
                if ($id === null || array_key_exists($id, $references) === false) {
                    if ($id !== null) {
                        $references[$id] = null;
                    }

                    $pending[] = $value;
                }
            }
        }
    }

    /**
     * @param array<array-key, mixed> $entries
     * @phpstan-assert array<non-empty-string, mixed> $entries
     * @psalm-assert array<non-empty-string, mixed> $entries
     * @throws InvalidArgumentException if a payload entry is unnamed
     */
    public static function assertNamedEntries(array $entries): void
    {
        foreach (array_keys($entries) as $name) {
            if (is_string($name) === false || $name === '') {
                throw new InvalidArgumentException('Queue task arguments and context attributes must have names.');
            }
        }
    }

    /**
     * @param array<string, true>|null $allowedClasses
     * @return array<array-key, mixed>
     * @throws InvalidArgumentException if a payload class is unavailable or not allowed
     */
    private static function objectProperties(object $value, ?array $allowedClasses): array
    {
        if ($value instanceof __PHP_Incomplete_Class) {
            $className = ((array)$value)['__PHP_Incomplete_Class_Name'] ?? null;

            throw new InvalidArgumentException(sprintf(
                'Queue payload class "%s" is unavailable or not allowed.',
                is_string($className) ? $className : 'unknown',
            ));
        }

        // PHP's native allowlist does not cover enums.
        if ($allowedClasses !== null && isset($allowedClasses[strtolower($value::class)]) === false) {
            throw new InvalidArgumentException(sprintf('Queue payload class "%s" is not allowed.', $value::class));
        }

        return (array)$value;
    }
}
