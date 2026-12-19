<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\exception;

use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use Throwable;

final class FactoryException extends RuntimeException implements ContainerExceptionInterface
{
    /**
     * @param non-empty-string $message
     */
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
