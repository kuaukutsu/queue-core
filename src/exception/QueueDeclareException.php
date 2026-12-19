<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\exception;

use kuaukutsu\queue\core\SchemaInterface;
use RuntimeException;
use Throwable;

final class QueueDeclareException extends RuntimeException
{
    public function __construct(SchemaInterface $schema, Throwable $previous)
    {
        parent::__construct(
            sprintf(
                '[%s] queue declare is failed: %s',
                $schema->getRoutingKey(),
                $previous->getMessage(),
            ),
            0,
            $previous,
        );
    }
}
